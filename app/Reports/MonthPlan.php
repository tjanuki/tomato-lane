<?php

namespace App\Reports;

use App\Models\Estimate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Working hours for all days of a month, for app:initialize-estimation and the
 * dialog on the Estimates page. Days that are already planned are left as they
 * are, unless they may be replaced. Nothing is stored before save().
 */
class MonthPlan
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** Smallest amount of time a planned day can be given: 0.5 hours. */
    private const UNIT_SECONDS = 1800;

    private const DAY_SECONDS = 24 * 3600;

    /** @var non-empty-list<non-empty-array<string, string>> Dates by day name, for the Monday to Sunday weeks the month touches. */
    public readonly array $weeks;

    /** @var array<string, int> Seconds by date, as stored now. */
    public readonly array $existing;

    /** @var array<string, int> New seconds by date, without the days that stay as they are. */
    public readonly array $changes;

    /**
     * @param  string  $month  YYYY-MM
     * @param  array<string, int>  $fixed  Seconds by day name.
     * @param  array<int, int>  $caps  Max seconds by week, where 0 is the first week. These weeks are planned in full, including days outside the month.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        private readonly User $user,
        private readonly string $month,
        private readonly array $fixed = [],
        array $caps = [],
        bool $replace = false,
    ) {
        $this->weeks = $this->weeks();
        $this->existing = $this->existingSeconds();
        $weekCount = count($this->weeks);

        if (array_diff_key($caps, $this->weeks) !== []) {
            throw new InvalidArgumentException("There are more weekly values than the {$weekCount} weeks of the month.");
        }

        $kept = $replace ? [] : $this->existing;
        $plan = [];

        foreach ($this->weeks as $index => $week) {
            $plan += isset($caps[$index])
                ? $this->planCappedWeek($week, $caps[$index], $kept)
                : $this->planUncappedWeek($week, $kept);
        }

        $this->changes = array_filter(
            $plan,
            fn (int $seconds, string $date) => ($this->existing[$date] ?? null) !== $seconds,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** The seconds of a day after save(), or null when it is not planned. */
    public function secondsOn(string $date): ?int
    {
        return $this->changes[$date] ?? $this->existing[$date] ?? null;
    }

    public function save(): void
    {
        $rows = [];

        foreach ($this->changes as $date => $seconds) {
            $rows[] = ['date' => $date, 'seconds' => $seconds];
        }

        // One statement, so a month is never planned in part.
        $this->user->estimates()->upsert($rows, ['user_id', 'date'], ['seconds']);
    }

    /** @return non-empty-list<non-empty-array<string, string>> */
    private function weeks(): array
    {
        $first = CarbonImmutable::parse("{$this->month}-01");
        $monday = $first->startOfWeek(CarbonInterface::MONDAY);
        $weeks = [];

        do {
            $week = [];

            foreach (self::DAYS as $offset => $day) {
                $week[$day] = $monday->addDays($offset)->toDateString();
            }

            $weeks[] = $week;
            $monday = $monday->addWeek();
        } while ($monday <= $first->endOfMonth());

        return $weeks;
    }

    /** @return array<string, int> */
    private function existingSeconds(): array
    {
        return $this->user->estimates()
            ->whereBetween('date', [$this->weeks[0]['mon'], $this->weeks[count($this->weeks) - 1]['sun']])
            ->get()
            ->toBase()
            ->mapWithKeys(fn (Estimate $estimate) => [$estimate->date->toDateString() => $estimate->seconds])
            ->all();
    }

    /**
     * Days without hours of their own get the base hours on weekdays and 0 on
     * weekends. Days outside the month are left alone.
     *
     * @param  array<string, string>  $week
     * @param  array<string, int>  $kept
     * @return array<string, int> Seconds by date.
     */
    private function planUncappedWeek(array $week, array $kept): array
    {
        $plan = [];

        foreach ($week as $day => $date) {
            if (! isset($kept[$date]) && str_starts_with($date, $this->month)) {
                $plan[$date] = $this->fixed[$day] ?? ($this->isWeekend($day) ? 0 : config()->integer('estimates.base_seconds'));
            }
        }

        return $plan;
    }

    /**
     * Days with hours of their own come first, then the open weekdays share
     * what is left of the weekly max equally, and Saturday gets the remainder.
     *
     * @param  array<string, string>  $week
     * @param  array<string, int>  $kept
     * @return array<string, int> Seconds by date.
     */
    private function planCappedWeek(array $week, int $cap, array $kept): array
    {
        $newDays = array_filter($week, fn (string $date) => ! isset($kept[$date]));
        $remaining = (int) max(0, $cap - array_sum(array_intersect_key($kept, array_flip($week))));
        $plan = array_fill_keys(array_values($newDays), 0);

        foreach (array_intersect_key($newDays, $this->fixed) as $day => $date) {
            $plan[$date] = $this->roundDown(min($this->fixed[$day], $remaining));
            $remaining -= $plan[$date];
        }

        $openDays = array_diff_key($newDays, $this->fixed);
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
                throw new InvalidArgumentException("The weekly max for the week of {$week['mon']} would put more than 24 hours on {$date}.");
            }
        }

        return $plan;
    }

    private function roundDown(int $seconds): int
    {
        return intdiv($seconds, self::UNIT_SECONDS) * self::UNIT_SECONDS;
    }

    private function isWeekend(string $day): bool
    {
        return in_array($day, ['sat', 'sun'], true);
    }
}
