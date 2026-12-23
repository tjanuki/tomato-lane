<?php

namespace App\Console\Commands;

use App\Models\Estimate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InitializeEstimation extends Command
{
    /** Smallest amount of time a planned day can be given: 0.5 hours. */
    private const UNIT_SECONDS = 1800;

    private const DAY_SECONDS = 24 * 3600;

    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $signature = 'app:initialize-estimation
        {YearMonth? : The month to plan, e.g. 2027-01. Defaults to this month}
        {--user= : Email of the user to plan for. Not needed when there is only one}
        {--weekly= : Comma-separated max hours per Monday-Sunday week, from the week containing the 1st (e.g. 30,32,32,18,0). These weeks are filled in full, including days outside the month}
        {--mon= : Hours for Mondays}
        {--tue= : Hours for Tuesdays}
        {--wed= : Hours for Wednesdays}
        {--thu= : Hours for Thursdays}
        {--fri= : Hours for Fridays}
        {--sat= : Hours for Saturdays (default: 0, plus any weekly remainder)}
        {--sun= : Hours for Sundays (default: 0)}';

    protected $description = 'Plan the working hours of a month. Days that are already planned are left as they are.';

    public function handle(): int
    {
        // Plan the whole month before saving, so invalid options never leave partial data.
        try {
            $user = $this->user();
            $first = $this->firstDay();
            $mondays = $this->mondays($first);
            $existing = $this->existingSeconds($user, $mondays[0], $mondays[count($mondays) - 1]->addDays(6));
            $fixed = $this->dayOptions();
            $caps = $this->weeklyOption(count($mondays));
            $plan = [];
            $weekPlans = [];

            foreach ($mondays as $index => $monday) {
                $week = $this->weekDates($monday);
                $weekPlans[$index] = isset($caps[$index])
                    ? $this->planCappedWeek($week, $caps[$index], $fixed, $existing)
                    : $this->planUncappedWeek($week, $first, $fixed, $existing);
                $plan += $weekPlans[$index];
            }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Planning {$first->format('Y-m')} for {$user->email}...");

        DB::transaction(function () use ($user, $plan) {
            foreach ($plan as $date => $seconds) {
                $user->estimates()->create(['date' => $date, 'seconds' => $seconds]);
            }
        });

        foreach ($caps as $index => $cap) {
            $this->printWeek($index + 1, $this->weekDates($mondays[$index]), $weekPlans[$index], $existing, $cap);
        }

        $this->info(count($plan).' days planned.');

        return self::SUCCESS;
    }

    private function user(): User
    {
        if ($this->option('user') !== null) {
            return User::query()->where('email', $this->option('user'))->first()
                ?? throw new InvalidArgumentException('There is no user with that email address.');
        }

        $users = User::query()->limit(2)->get();

        if ($users->count() !== 1) {
            throw new InvalidArgumentException('Say who to plan for with --user=<email>.');
        }

        return $users->firstOrFail();
    }

    private function firstDay(): CarbonImmutable
    {
        $month = $this->argument('YearMonth')
            ?? CarbonImmutable::now(config()->string('app.user_timezone'))->format('Y-m');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException("The month must look like 2027-01, but got \"{$month}\".");
        }

        return CarbonImmutable::parse("{$month}-01");
    }

    /** @return non-empty-list<CarbonImmutable> The Mondays of the weeks the month touches. */
    private function mondays(CarbonImmutable $first): array
    {
        $mondays = [$first->startOfWeek(CarbonInterface::MONDAY)];

        while (($next = $mondays[count($mondays) - 1]->addWeek()) <= $first->endOfMonth()) {
            $mondays[] = $next;
        }

        return $mondays;
    }

    /**
     * Days without an option get the base hours on weekdays and 0 on weekends.
     * Days outside the month are left alone.
     *
     * @param  array<string, string>  $week
     * @param  array<string, int>  $fixed
     * @param  array<string, int>  $existing
     * @return array<string, int> Seconds by date.
     */
    private function planUncappedWeek(array $week, CarbonImmutable $first, array $fixed, array $existing): array
    {
        $plan = [];

        foreach ($week as $day => $date) {
            if (! isset($existing[$date]) && str_starts_with($date, $first->format('Y-m'))) {
                $plan[$date] = $fixed[$day] ?? ($this->isWeekend($day) ? 0 : config()->integer('estimates.base_seconds'));
            }
        }

        return $plan;
    }

    /**
     * Days with an option come first, then the open weekdays share what is
     * left of the weekly max equally, and Saturday gets the remainder.
     *
     * @param  array<string, string>  $week
     * @param  array<string, int>  $fixed
     * @param  array<string, int>  $existing
     * @return array<string, int> Seconds by date.
     */
    private function planCappedWeek(array $week, int $cap, array $fixed, array $existing): array
    {
        $newDays = array_filter($week, fn (string $date) => ! isset($existing[$date]));
        $remaining = (int) max(0, $cap - array_sum(array_intersect_key($existing, array_flip($week))));
        $plan = array_fill_keys(array_values($newDays), 0);

        foreach (array_intersect_key($newDays, $fixed) as $day => $date) {
            $plan[$date] = $this->roundDown(min($fixed[$day], $remaining));
            $remaining -= $plan[$date];
        }

        $openDays = array_diff_key($newDays, $fixed);
        $openWeekdays = array_filter($openDays, fn (string $day) => ! $this->isWeekend($day), ARRAY_FILTER_USE_KEY);

        if ($openWeekdays !== []) {
            $share = $this->roundDown(intdiv($remaining, count($openWeekdays)));

            foreach ($openWeekdays as $date) {
                $plan[$date] = $share;
                $remaining -= $share;
            }
        }

        if (isset($openDays['sat'])) {
            $plan[$openDays['sat']] = $this->roundDown($remaining);
        }

        foreach ($plan as $date => $seconds) {
            if ($seconds > self::DAY_SECONDS) {
                throw new InvalidArgumentException("The --weekly value for the week of {$week['mon']} would put more than 24 hours on {$date}.");
            }
        }

        return $plan;
    }

    /** @return array<string, int> Seconds by date. */
    private function existingSeconds(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $user->estimates()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->toBase()
            ->mapWithKeys(fn (Estimate $estimate) => [$estimate->date->toDateString() => $estimate->seconds])
            ->all();
    }

    /** @return non-empty-array<string, string> Dates by day name, Monday to Sunday. */
    private function weekDates(CarbonImmutable $monday): array
    {
        $week = [];

        foreach (self::DAYS as $offset => $day) {
            $week[$day] = $monday->addDays($offset)->toDateString();
        }

        return $week;
    }

    /** @return array<string, int> Seconds by day name, for the options that were given. */
    private function dayOptions(): array
    {
        $fixed = [];

        foreach (self::DAYS as $day) {
            if ($this->option($day) === null) {
                continue;
            }

            $fixed[$day] = $this->parseHours($day, $this->option($day));

            if ($fixed[$day] > self::DAY_SECONDS) {
                throw new InvalidArgumentException("The --{$day} option cannot be more than 24 hours.");
            }
        }

        return $fixed;
    }

    /** @return list<int> Max seconds for each week, from the first week. */
    private function weeklyOption(int $weekCount): array
    {
        if ($this->option('weekly') === null) {
            return [];
        }

        $caps = array_map(
            fn (string $hours) => $this->parseHours('weekly', $hours),
            explode(',', $this->option('weekly')),
        );

        if (count($caps) > $weekCount) {
            throw new InvalidArgumentException('The --weekly option has '.count($caps)." values, but the month only has {$weekCount} weeks.");
        }

        return $caps;
    }

    private function parseHours(string $option, string $hours): int
    {
        $hours = trim($hours);

        if (! preg_match('/^\d{1,3}(\.[05])?$/', $hours)) {
            throw new InvalidArgumentException("The --{$option} option must use hours in steps of 0.5, but got \"{$hours}\".");
        }

        return (int) ((float) $hours * 3600);
    }

    private function roundDown(int $seconds): int
    {
        return intdiv($seconds, self::UNIT_SECONDS) * self::UNIT_SECONDS;
    }

    private function isWeekend(string $day): bool
    {
        return in_array($day, ['sat', 'sun'], true);
    }

    /**
     * @param  non-empty-array<string, string>  $week
     * @param  array<string, int>  $weekPlan
     * @param  array<string, int>  $existing
     */
    private function printWeek(int $number, array $week, array $weekPlan, array $existing, int $cap): void
    {
        $days = [];
        $total = 0;

        foreach ($week as $day => $date) {
            $seconds = $weekPlan[$date] ?? $existing[$date] ?? 0;
            $total += $seconds;
            $days[] = ucfirst($day).' '.round($seconds / 3600, 2).(isset($existing[$date]) ? '*' : '');
        }

        $this->line("Week {$number} ({$week['mon']} to {$week['sun']}): ".implode(', ', $days));

        if ($total !== $cap) {
            $this->warn('  Total is '.round($total / 3600, 2).'h, but the weekly max is '.round($cap / 3600, 2).'h.');
        }

        if (array_intersect_key($existing, array_flip($week)) !== []) {
            $this->line('  * already planned, left unchanged');
        }
    }
}
