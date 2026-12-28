<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Reports\MonthPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

class InitializeEstimation extends Command
{
    private const DAY_SECONDS = 24 * 3600;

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
        try {
            $user = $this->user();
            $month = $this->month();
            $caps = $this->weeklyOption();
            $plan = new MonthPlan($user, $month, $this->dayOptions(), $caps);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Planning {$month} for {$user->email}...");
        $plan->save();

        foreach ($caps as $index => $cap) {
            $this->printWeek($index + 1, $plan, $cap);
        }

        $this->info(count($plan->changes).' days planned.');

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

    private function month(): string
    {
        $month = $this->argument('YearMonth')
            ?? CarbonImmutable::now(config()->string('app.user_timezone'))->format('Y-m');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException("The month must look like 2027-01, but got \"{$month}\".");
        }

        return $month;
    }

    /** @return array<string, int> Seconds by day name, for the options that were given. */
    private function dayOptions(): array
    {
        $fixed = [];

        foreach (MonthPlan::DAYS as $day) {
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
    private function weeklyOption(): array
    {
        if ($this->option('weekly') === null) {
            return [];
        }

        return array_map(
            fn (string $hours) => $this->parseHours('weekly', $hours),
            explode(',', $this->option('weekly')),
        );
    }

    private function parseHours(string $option, string $hours): int
    {
        $hours = trim($hours);

        if (! preg_match('/^\d{1,3}(\.[05])?$/', $hours)) {
            throw new InvalidArgumentException("The --{$option} option must use hours in steps of 0.5, but got \"{$hours}\".");
        }

        return (int) ((float) $hours * 3600);
    }

    private function printWeek(int $number, MonthPlan $plan, int $cap): void
    {
        $week = $plan->weeks[$number - 1];
        $days = [];
        $total = 0;

        foreach ($week as $day => $date) {
            $seconds = $plan->secondsOn($date) ?? 0;
            $total += $seconds;
            $days[] = ucfirst($day).' '.round($seconds / 3600, 2).(isset($plan->existing[$date]) ? '*' : '');
        }

        $this->line("Week {$number} ({$week['mon']} to {$week['sun']}): ".implode(', ', $days));

        if ($total !== $cap) {
            $this->warn('  Total is '.round($total / 3600, 2).'h, but the weekly max is '.round($cap / 3600, 2).'h.');
        }

        if (array_intersect_key($plan->existing, array_flip($week)) !== []) {
            $this->line('  * already planned, left unchanged');
        }
    }
}
