<?php

namespace App\Timer;

use App\Enums\EntryType;
use App\Enums\TaskColor;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Finished time: reading it, exporting it and correcting it by hand. */
class TimeLog
{
    /**
     * Finished entries, oldest first.
     *
     * @return list<array{id: int, taskId: int, taskName: string, color: string, date: string, from: string, to: string|null, seconds: int, type: string, sessionId: int|null, completed: bool}>
     */
    public function entries(User $user, LogFilter $filter): array
    {
        return array_values($this->query($user, $filter)->get()
            ->map(fn (TimeEntry $entry) => [
                'id' => $entry->id,
                'taskId' => $entry->task_id,
                'taskName' => $entry->task->name,
                'color' => $entry->task->color->value,
                ...$entry->wallClock(),
                'seconds' => (int) $entry->seconds,
                'type' => $entry->session->kind->value ?? EntryType::Manual->value,
                'sessionId' => $entry->timer_session_id,
                'completed' => $entry->session?->isCompletedPomodoro() ?? false,
            ])->all());
    }

    /**
     * Hours per day and task, newest day first, with a total. The weekly
     * report reads this format: keep the columns and the last row as they are.
     *
     * @return list<list<string>>
     */
    public function exportRows(User $user, LogFilter $filter): array
    {
        $timezone = config()->string('app.user_timezone');
        $rows = [];
        $total = 0.0;

        $groups = $this->query($user, $filter)->get()
            ->groupBy(fn (TimeEntry $entry) => $entry->started_at->setTimezone($timezone)->toDateString().'|'.$entry->task_id)
            ->sortKeysUsing(fn (string $a, string $b) => substr($b, 0, 10) <=> substr($a, 0, 10));

        foreach ($groups as $key => $entries) {
            $hours = round((int) $entries->sum('seconds') / 3600, 1);
            $total += $hours;
            $rows[] = [substr((string) $key, 0, 10), $entries->firstOrFail()->task->name, number_format($hours, 1, '.', '')];
        }

        return [
            ['Date', 'Task Name', 'Spent (Hours)'],
            ...$rows,
            ['Total', '', number_format($total, 1, '.', '')],
        ];
    }

    /**
     * Add time by hand, or correct an entry. Times are on the user's clock;
     * a "to" before "from" is on the next day.
     */
    public function save(User $user, ?TimeEntry $entry, Task $task, string $date, string $from, string $to): void
    {
        DB::transaction(function () use ($user, $entry, $task, $date, $from, $to) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $entry?->refresh();

            if ($entry && ! $entry->ended_at) {
                $this->reject('to', 'This entry is still running. Stop the timer first.');
            }

            [$start, $end] = $this->resolve($user, $entry, $date, $from, $to);

            if ($end <= $start) {
                $this->reject('to', 'The "To" time must be after the "From" time.');
            }

            if ($end->isFuture() && ! $entry?->ended_at?->equalTo($end)) {
                $this->reject('to', "The time can't be in the future.");
            }

            if ($this->overlaps($user, $entry, $start, $end)) {
                $this->reject('from', 'That time range overlaps an existing entry.');
            }

            $entry ??= new TimeEntry;
            $entry->user_id = $user->id;
            $entry->fill(['task_id' => $task->id, 'started_at' => $start, 'ended_at' => $end])->save();
        });
    }

    /** Delete an entry. Deleting the running one discards it and stops the timer. */
    public function delete(User $user, TimeEntry $entry): void
    {
        DB::transaction(function () use ($user, $entry) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $entry->refresh();

            $session = $entry->session;
            $entry->delete();

            if (! $session) {
                return;
            }

            if ($session->entries()->doesntExist()) {
                $session->delete();
            } elseif (! $entry->ended_at) {
                // What was done on earlier tasks in this session stays.
                $session->update(['ended_at' => $entry->started_at]);
            }
        });
    }

    /** @return Builder<TimeEntry> */
    private function query(User $user, LogFilter $filter): Builder
    {
        return TimeEntry::query()
            ->with(['task', 'session'])
            ->where('user_id', $user->id)
            ->whereNotNull('ended_at')
            ->when($filter->from, fn (Builder $query, CarbonImmutable $from) => $query->where('started_at', '>=', $from))
            ->when($filter->until, fn (Builder $query, CarbonImmutable $until) => $query->where('started_at', '<', $until))
            ->when($filter->taskId, fn (Builder $query, int $taskId) => $query->where('task_id', $taskId))
            ->when($filter->defaultProjects, fn (Builder $query) => $query->whereHas('task', fn (Builder $task) => $task
                ->whereIn('color', $user->projects()->where('is_default', true)->select('color'))))
            ->when($filter->color, fn (Builder $query, TaskColor $color) => $query->whereRelation('task', 'color', $color->value))
            ->when($filter->type, fn (Builder $query, EntryType $type) => $type === EntryType::Manual
                ? $query->whereNull('timer_session_id')
                : $query->whereRelation('session', 'kind', $type->value))
            ->orderBy('started_at')
            ->orderBy('id');
    }

    /**
     * The form works in whole minutes. A time that was not changed keeps its
     * seconds, and a new start within the last minute of another entry moves
     * to that entry's end, so "from 10:36" fits after one that ended 10:36:40.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function resolve(User $user, ?TimeEntry $entry, string $date, string $from, string $to): array
    {
        $timezone = config()->string('app.user_timezone');
        $start = CarbonImmutable::parse("$date $from", $timezone);
        $end = CarbonImmutable::parse("$date $to", $timezone);

        if ($to < $from) {
            $end = $end->addDay();
        }

        // Query bindings carry no timezone, so compare in UTC.
        $start = $start->utc();
        $end = $end->utc();

        $sameMinute = fn (?CarbonImmutable $old, CarbonImmutable $new) => $old?->startOfMinute()->equalTo($new) ?? false;

        if ($entry && $sameMinute($entry->started_at, $start)) {
            $start = $entry->started_at;
        } else {
            $previousEnd = $this->others($user, $entry)
                ->where('started_at', '<', $start)
                ->where('ended_at', '>', $start)
                ->where('ended_at', '<', $start->addMinute())
                ->orderByDesc('ended_at')
                ->first()?->ended_at;
            $start = $previousEnd ?? $start;
        }

        if ($entry?->ended_at && $sameMinute($entry->ended_at, $end)) {
            $end = $entry->ended_at;
        }

        return [$start, $end];
    }

    private function overlaps(User $user, ?TimeEntry $entry, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $this->others($user, $entry)
            ->where('started_at', '<', $end)
            ->where(fn (Builder $query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $start))
            ->exists();
    }

    /** @return Builder<TimeEntry> */
    private function others(User $user, ?TimeEntry $entry): Builder
    {
        return TimeEntry::query()
            ->where('user_id', $user->id)
            ->when($entry, fn (Builder $query, TimeEntry $entry) => $query->whereKeyNot($entry->id));
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
