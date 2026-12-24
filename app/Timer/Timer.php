<?php

namespace App\Timer;

use App\Enums\TimerKind;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimerSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The pomodoro timer and stopwatch. The server stores only start and end times; the browser
 * works out the clock from them.
 */
class Timer
{
    public const WORK_SECONDS = 25 * 60;

    public const SHORT_BREAK_SECONDS = 5 * 60;

    public const LONG_BREAK_SECONDS = 15 * 60;

    /** Every fourth break of the day is the long one. */
    public const BREAKS_PER_CYCLE = 4;

    /** A session stopped sooner than this was a mis-click and is not kept. */
    public const MINIMUM_SECONDS = 20;

    /** How far ahead the browser's clock may be when it reports 00:00. */
    private const CLOCK_TOLERANCE_SECONDS = 5;

    /** Start a new pomodoro or stopwatch, ending whatever is running. */
    public function start(User $user, Task $task, TimerKind $kind = TimerKind::Pomodoro): void
    {
        $this->transition($user, function (?TimerSession $running, CarbonImmutable $now) use ($user, $task, $kind) {
            $this->close($running, $now);

            $session = $user->timerSessions()->create([
                'kind' => $kind,
                'planned_seconds' => $this->plannedSeconds($kind),
                'started_at' => $now,
            ]);
            $this->openEntry($session, $task, $now);
        });
    }

    /** Move the running clock to another task without resetting it. */
    public function switchTask(User $user, Task $task): void
    {
        $this->transition($user, function (?TimerSession $running, CarbonImmutable $now) use ($task) {
            if (! $running || $running->kind === TimerKind::Break) {
                return;
            }

            $current = $running->entries()->whereNull('ended_at')->first();

            if ($current?->task_id === $task->id) {
                return;
            }

            $current?->update(['ended_at' => $now]);
            $this->openEntry($running, $task, $now);
        });
    }

    /**
     * Show the running clock as a pomodoro or as a stopwatch. It is the same
     * session: the time so far counts either way.
     */
    public function switchMode(User $user, TimerKind $kind): void
    {
        $this->transition($user, function (?TimerSession $running) use ($kind) {
            if ($running && $running->kind !== TimerKind::Break) {
                $running->update(['kind' => $kind, 'planned_seconds' => $this->plannedSeconds($kind)]);
            }
        });
    }

    /** Stop working. */
    public function stop(User $user): void
    {
        $this->transition($user, function (?TimerSession $running, CarbonImmutable $now) {
            if ($running?->kind !== TimerKind::Break) {
                $this->close($running, $now);
            }
        });
    }

    /** Log a pomodoro that reached 00:00 and start its break. */
    public function takeBreak(User $user): void
    {
        $this->transition($user, function (?TimerSession $running, CarbonImmutable $now) use ($user) {
            if ($running?->kind !== TimerKind::Pomodoro) {
                return;
            }

            $elapsed = $running->started_at->diffInSeconds($now);

            if ($elapsed < $running->planned_seconds - self::CLOCK_TOLERANCE_SECONDS) {
                throw ValidationException::withMessages(['timer' => 'The pomodoro is not finished yet.']);
            }

            // At least the full length, so that a fast browser clock cannot
            // turn a finished pomodoro into an unfinished one.
            $end = $now->max($running->started_at->addSeconds($running->planned_seconds));
            $this->close($running, $end);

            $user->timerSessions()->create([
                'kind' => TimerKind::Break,
                'planned_seconds' => $this->nextBreakSeconds($user),
                'started_at' => $now,
            ]);
        });
    }

    /** Dismiss the running break. */
    public function endBreak(User $user): void
    {
        $this->transition($user, function (?TimerSession $running, CarbonImmutable $now) {
            if ($running?->kind === TimerKind::Break) {
                $this->close($running, $now);
            }
        });
    }

    /** Stop the timer if it is running on this task, before it is deleted. */
    public function release(Task $task): void
    {
        $this->transition($task->user, function (?TimerSession $running, CarbonImmutable $now) use ($task) {
            if ($running?->entries()->whereNull('ended_at')->where('task_id', $task->id)->exists()) {
                $this->close($running, $now);
            }
        });
    }

    /**
     * What a page needs to draw the timer.
     *
     * @return array{session: array{id: int, kind: string, startedAt: string, plannedSeconds: int|null, taskId: int|null, taskStartedAt: string|null}|null, nextBreakSeconds: int, lastTaskId: int|null, utcOffset: int, today: array{seconds: int, pomodoros: int, entries: list<array{id: int, taskId: int, date: string, from: string, to: string|null}>}, tasks: list<array{id: int, name: string, color: string}>}
     */
    public function snapshot(User $user): array
    {
        $session = $this->running($user);
        $entry = $session?->entries()->whereNull('ended_at')->first();
        [$from, $until] = $this->today();

        $entries = $user->timeEntries()->where('started_at', '>=', $from)->where('started_at', '<', $until);
        $latest = $entries->clone()->latest('started_at')->latest('id')->limit(2)->get();
        $lastTaskId = $user->timeEntries()->latest('started_at')->latest('id')->first()?->task_id;

        return [
            'session' => $session ? [
                'id' => $session->id,
                'kind' => $session->kind->value,
                'startedAt' => $session->started_at->toIso8601ZuluString(),
                'plannedSeconds' => $session->planned_seconds,
                'taskId' => $entry?->task_id,
                'taskStartedAt' => $entry?->started_at->toIso8601ZuluString(),
            ] : null,
            'nextBreakSeconds' => $this->nextBreakSeconds($user),
            'lastTaskId' => $lastTaskId,
            'utcOffset' => CarbonImmutable::now(config()->string('app.user_timezone'))->utcOffset(),
            'today' => [
                'seconds' => (int) $entries->clone()->sum('seconds'),
                'pomodoros' => $user->timerSessions()
                    ->completedPomodoros()
                    ->whereHas('entries', fn (Builder $query) => $query
                        ->where('started_at', '>=', $from)
                        ->where('started_at', '<', $until))
                    ->count(),
                'entries' => array_values($latest->map(fn (TimeEntry $entry) => [
                    'id' => $entry->id,
                    'taskId' => $entry->task_id,
                    ...$entry->wallClock(),
                ])->all()),
            ],
            // The cards named above, for pages that do not have the board.
            'tasks' => array_values($user->tasks()
                ->whereKey([...$latest->pluck('task_id')->all(), $entry?->task_id, $lastTaskId])
                ->get(['id', 'name', 'color'])
                ->map(fn (Task $task) => ['id' => $task->id, 'name' => $task->name, 'color' => $task->color->value])
                ->all()),
        ];
    }

    /**
     * Run one change at a time per user: the row lock makes a second tab wait
     * and then see the result of the first.
     *
     * @param  Closure(TimerSession|null, CarbonImmutable): void  $change
     */
    private function transition(User $user, Closure $change): void
    {
        DB::transaction(function () use ($user, $change) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $change($this->running($user), CarbonImmutable::now()->startOfSecond());
        });
    }

    private function plannedSeconds(TimerKind $kind): ?int
    {
        return $kind === TimerKind::Stopwatch ? null : self::WORK_SECONDS;
    }

    private function running(User $user): ?TimerSession
    {
        return $user->timerSessions()->whereNull('ended_at')->first();
    }

    private function openEntry(TimerSession $session, Task $task, CarbonImmutable $now): void
    {
        $entry = new TimeEntry(['task_id' => $task->id, 'timer_session_id' => $session->id, 'started_at' => $now]);
        $entry->user_id = $session->user_id;
        $entry->save();
    }

    private function close(?TimerSession $session, CarbonImmutable $end): void
    {
        if (! $session) {
            return;
        }

        if ($session->kind === TimerKind::Break) {
            // A break nobody came back from still lasted only as planned.
            $end = $end->min($session->started_at->addSeconds((int) $session->planned_seconds));
        } elseif ($session->started_at->diffInSeconds($end) < self::MINIMUM_SECONDS) {
            $session->delete();

            return;
        }

        $session->entries()->whereNull('ended_at')->update(['ended_at' => $end]);
        $session->update(['ended_at' => $end]);
    }

    private function nextBreakSeconds(User $user): int
    {
        [$from, $until] = $this->today();

        $taken = $user->timerSessions()
            ->where('kind', TimerKind::Break)
            ->where('started_at', '>=', $from)
            ->where('started_at', '<', $until)
            ->count();

        return ($taken + 1) % self::BREAKS_PER_CYCLE === 0
            ? self::LONG_BREAK_SECONDS
            : self::SHORT_BREAK_SECONDS;
    }

    /**
     * The user's calendar day, in UTC.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function today(): array
    {
        $start = CarbonImmutable::now(config()->string('app.user_timezone'))->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }
}
