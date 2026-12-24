<?php

namespace App\Reports;

use App\Enums\TaskColor;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Planned hours against the time spent on the default projects. Time counts on
 * the day it started, on the user's calendar, like in the CSV export.
 */
class WorkReport
{
    /** @var array<string, array<string, int>> Seconds by date and colour. */
    private array $spent;

    /** @var array<string, int> Seconds by date. */
    private array $planned;

    /** @var Collection<string, Project> By colour. */
    private Collection $projects;

    private CarbonImmutable $today;

    /** @var array{CarbonImmutable, CarbonImmutable} The full weeks that the month touches. */
    private array $weeks;

    /** All of the user's time, or with a month (YYYY-MM) only what its weeks need. */
    public function __construct(User $user, ?string $month = null)
    {
        $this->today = CarbonImmutable::now(config()->string('app.user_timezone'))->startOfDay();
        $first = $month === null ? $this->today->startOfMonth() : CarbonImmutable::parse("$month-01", $this->today->getTimezone());
        $this->weeks = [
            $first->startOfWeek(CarbonInterface::MONDAY),
            $first->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY),
        ];
        $range = $month === null ? null : $this->weeks;
        $this->projects = $user->projects()->orderBy('name')->get()->toBase()->keyBy(fn (Project $project) => $project->color->value);
        // Years of days: plain rows, because models take ten times as long.
        $this->planned = $user->estimates()->toBase()
            ->when($range, fn (Builder $query, array $range) => $query->whereBetween('date', [$range[0]->toDateString(), $range[1]->toDateString()]))
            ->pluck('seconds', 'date')->all();
        $this->spent = $this->secondsByDay($user, $range);
    }

    public function hasDefaultProjects(): bool
    {
        return $this->projects->contains('is_default', true);
    }

    public function today(): string
    {
        return $this->today->toDateString();
    }

    /**
     * Today, this week and this month: what was planned, what is done, and
     * which projects the time went to.
     *
     * @return list<array{key: string, planned: int, spent: int, projects: list<array{color: string, name: string, isDefault: bool, seconds: int}>}>
     */
    public function periods(): array
    {
        $periods = [
            'today' => [$this->today, $this->today],
            'week' => [$this->today->startOfWeek(CarbonInterface::MONDAY), $this->today->endOfWeek(CarbonInterface::SUNDAY)],
            'month' => [$this->today->startOfMonth(), $this->today->endOfMonth()],
        ];

        return array_map(function (string $key, array $range) {
            $days = $this->days(...$range);

            return [
                'key' => $key,
                'planned' => (int) array_sum(array_column($days, 'planned')),
                'spent' => (int) array_sum(array_column($days, 'spent')),
                'projects' => $this->projectTotals(array_column($days, 'date')),
            ];
        }, array_keys($periods), $periods);
    }

    /**
     * The Monday to Sunday weeks that the month touches.
     *
     * @return list<array{date: string, planned: int|null, spent: int}>
     */
    public function monthDays(): array
    {
        return $this->days(...$this->weeks);
    }

    /** @return list<array{date: string, planned: int|null, spent: int}> */
    public function weekDays(): array
    {
        return $this->days(
            $this->today->startOfWeek(CarbonInterface::MONDAY),
            $this->today->endOfWeek(CarbonInterface::SUNDAY),
        );
    }

    /**
     * Every month with planned or spent time up to this one, newest first.
     *
     * @return list<array{month: string, planned: int, spent: int}>
     */
    public function months(): array
    {
        $months = [];

        foreach (array_unique([...array_keys($this->planned), ...array_keys($this->spent)]) as $date) {
            $month = substr($date, 0, 7);
            $months[$month] ??= ['month' => $month, 'planned' => 0, 'spent' => 0];
            $months[$month]['planned'] += $this->planned[$date] ?? 0;
            $months[$month]['spent'] += $this->spentOn($date);
        }

        krsort($months);

        return array_values(array_filter(
            $months,
            fn (array $month) => $month['month'] <= $this->today->format('Y-m') && $month['planned'] + $month['spent'] > 0,
        ));
    }

    /** @return list<array{date: string, planned: int|null, spent: int}> */
    private function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];

        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $days[] = ['date' => $date, 'planned' => $this->planned[$date] ?? null, 'spent' => $this->spentOn($date)];
        }

        return $days;
    }

    /** Seconds spent on default projects. */
    private function spentOn(string $date): int
    {
        return (int) array_sum(array_filter(
            $this->spent[$date] ?? [],
            fn (string $color) => $this->projects->get($color)->is_default ?? false,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * @param  list<string>  $dates
     * @return list<array{color: string, name: string, isDefault: bool, seconds: int}>
     */
    private function projectTotals(array $dates): array
    {
        $totals = [];

        foreach ($dates as $date) {
            foreach ($this->spent[$date] ?? [] as $color => $seconds) {
                $totals[$color] = ($totals[$color] ?? 0) + $seconds;
            }
        }

        arsort($totals);

        return array_map(fn (string $color) => [
            'color' => TaskColor::from($color)->tint()['dot'],
            'name' => $this->projects->get($color)->name ?? ucfirst($color),
            'isDefault' => $this->projects->get($color)->is_default ?? false,
            'seconds' => $totals[$color],
        ], array_keys($totals));
    }

    /**
     * Grouped here and not in SQL, so that the days do not depend on how
     * recent the database's own timezone data is.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $range
     * @return array<string, array<string, int>>
     */
    private function secondsByDay(User $user, ?array $range): array
    {
        $timezone = new DateTimeZone(config()->string('app.user_timezone'));
        $days = [];

        $entries = $user->timeEntries()->toBase()
            ->join('tasks', 'tasks.id', '=', 'time_entries.task_id')
            ->whereNotNull('time_entries.ended_at')
            // Query bindings carry no timezone, so compare in UTC.
            ->when($range, fn (Builder $query, array $range) => $query->whereBetween('time_entries.started_at', [$range[0]->utc(), $range[1]->utc()]))
            ->get(['time_entries.started_at', 'time_entries.seconds', 'tasks.color']);

        foreach ($entries as $entry) {
            $date = (new DateTimeImmutable($entry->started_at))->setTimezone($timezone)->format('Y-m-d');
            $days[$date][$entry->color] = ($days[$date][$entry->color] ?? 0) + (int) $entry->seconds;
        }

        return $days;
    }
}
