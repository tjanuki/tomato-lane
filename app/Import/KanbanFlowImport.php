<?php

namespace App\Import;

use App\Enums\ColumnKind;
use App\Enums\TaskColor;
use App\Enums\TimerKind;
use App\Models\Column;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimerSession;
use App\Models\User;
use App\Timer\Timer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Copies the old kanbanflow-dashboard into a user's board.
 *
 * The old app only had a total for time that came from KanbanFlow itself.
 * Here time is always the sum of time entries, so whatever a card's entries do
 * not account for becomes one entry added by hand on the card's date.
 */
class KanbanFlowImport
{
    /** When the entries made up for a day start, if they fit in it. */
    private const DAY_START_SECONDS = 8 * 3600;

    private const DAY_SECONDS = 24 * 3600;

    private readonly string $userTimezone;

    /** @var array<string, int> */
    private array $counts = [
        'projects' => 0,
        'columns' => 0,
        'cards' => 0,
        'subtasks' => 0,
        'time entries' => 0,
        'entries made up from totals' => 0,
        'breaks' => 0,
        'planned days' => 0,
    ];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, int> Seconds of made-up entries by date. */
    private array $madeUp = [];

    /**
     * The old app stored wall-clock times without a timezone.
     *
     * @param  string  $timezone  The timezone they were written in.
     * @param  CarbonImmutable|null  $until  When the old app moved on to the user's current timezone, if it did.
     * @param  array<string, TaskColor>  $colors  Old colours this app does not have, by the one they become.
     */
    public function __construct(
        private readonly Connection $source,
        private readonly User $user,
        private readonly string $timezone,
        private readonly ?CarbonImmutable $until = null,
        private readonly array $colors = [],
    ) {
        $this->userTimezone = config()->string('app.user_timezone');
    }

    /**
     * Must run in a transaction: a failure halfway leaves half a board.
     *
     * @return array{counts: array<string, int>, warnings: list<string>, sourceSeconds: int, importedSeconds: int}
     */
    public function run(): array
    {
        $this->projects();
        $tasks = $this->tasks($this->columns());
        $this->entries($tasks);
        $this->remainders($tasks);
        $this->breaks();
        $this->estimates();

        return [
            'counts' => $this->counts,
            'warnings' => $this->warnings,
            'sourceSeconds' => (int) $this->source->table('tasks')->sum('total_seconds_spent'),
            'importedSeconds' => (int) $this->user->timeEntries()->sum('seconds'),
        ];
    }

    private function projects(): void
    {
        $seen = [];

        foreach ($this->rows('projects') as $row) {
            $color = $this->color($row->color);

            if ($color === null) {
                $this->warnings[] = "Project \"{$row->name}\" skipped: unknown color \"{$row->color}\".";

                continue;
            }

            // A color can only name one project, and the old color was given it.
            if (! $this->isRenamed($row->color) && in_array($color, $this->colors, true)) {
                $this->warnings[] = "Project \"{$row->name}\" skipped: {$color->value} is \"".array_search($color, $this->colors, true).'" now.';

                continue;
            }

            $project = $this->user->projects()->firstOrNew(['color' => $color]);

            // Here a color is one project; the old app did not enforce that.
            if (isset($seen[$color->value])) {
                $this->warnings[] = "Projects \"{$project->name}\" and \"{$row->name}\" share a color; the last one names it.";
            }

            $seen[$color->value] = true;

            $project->fill(['name' => $row->name, 'is_default' => $project->is_default || $row->is_default])->save();
            $this->counts['projects']++;
        }
    }

    /**
     * Match the columns by name and take over their order.
     *
     * @return array<int, Column> By old id.
     */
    private function columns(): array
    {
        $byName = $this->user->columns()->get()->toBase()->keyBy(fn (Column $column) => $column->name);
        $columns = [];
        $position = 0;

        foreach ($this->rows('columns')->sortBy('position') as $row) {
            $column = $byName->get($row->name) ?? $this->user->columns()->make([
                'name' => $row->name,
                'kind' => $row->type === 'day' ? ColumnKind::Day : ColumnKind::List,
            ]);
            $column->fill(['position' => $position++, 'wip_limit' => $row->wip_limit ?: null])->save();
            $byName->put($row->name, $column);
            $columns[$row->id] = $column;
            $this->counts['columns']++;
        }

        // Columns only this board has keep their order, after the others.
        $known = array_map(fn (Column $column) => $column->id, $columns);
        foreach ($byName->whereNotIn('id', $known) as $column) {
            $column->update(['position' => $position++]);
        }

        return $columns;
    }

    /**
     * Cards that KanbanFlow's webhook created were never on the old board.
     * They are history, so they go to Done on their date.
     *
     * @param  array<int, Column>  $columns
     * @return array<int, array{task: Task, row: stdClass}> By old id.
     */
    private function tasks(array $columns): array
    {
        $done = $this->user->columns()->where('kind', ColumnKind::Done)->firstOrFail();
        $subTasks = $this->rows('sub_tasks')->groupBy('task_id');
        $positions = [];
        $tasks = [];

        $rows = $this->rows('tasks')->sortBy([
            fn (stdClass $a, stdClass $b) => ($a->board_column_id === null) <=> ($b->board_column_id === null),
            fn (stdClass $a, stdClass $b) => $a->board_column_id === null
                ? [$a->date, $a->id] <=> [$b->date, $b->id]
                : [$a->position, $a->id] <=> [$b->position, $b->id],
        ]);

        foreach ($rows as $row) {
            $column = $columns[$row->board_column_id] ?? $done;
            $color = $this->color($row->color);

            if ($color === null) {
                $this->warnings[] = "Card \"{$row->name}\" is white now: unknown color \"{$row->color}\".";
            }

            $positions[$column->id] ??= (int) $column->tasks()->max('position') + 1;

            $task = new Task([
                'column_id' => $column->id,
                'name' => $row->name,
                'description' => $row->description ?: null,
                'color' => $color ?? TaskColor::White,
                'position' => $positions[$column->id]++,
                'completed_at' => $column->isDone()
                    ? $this->time($row->completed_at ?? null) ?? $this->day($row)->setTime(12, 0)->utc()
                    : null,
            ]);
            $task->user_id = $this->user->id;
            $task->created_at = $this->time($row->created_at);
            $task->save();
            $this->counts['cards']++;

            foreach ($subTasks->get($row->id) ?? [] as $subTask) {
                $task->subTasks()->create(['name' => $subTask->name, 'finished' => (bool) $subTask->finished]);
                $this->counts['subtasks']++;
            }

            $tasks[$row->id] = ['task' => $task, 'row' => $row];
        }

        return $tasks;
    }

    /**
     * The parts of a pomodoro that was carried over to another task share the
     * time it started, and become one session again.
     *
     * @param  array<int, array{task: Task, row: stdClass}>  $tasks
     */
    private function entries(array $tasks): void
    {
        /** @var array<string, TimerSession> $sessions */
        $sessions = [];

        foreach ($this->rows('time_entries')->sortBy('started_at') as $row) {
            $start = $this->time($row->started_at);

            // The old app counted the stored seconds, also where the end time says otherwise.
            if (! isset($tasks[$row->task_id]) || ! $start || $row->ended_at === null || $row->seconds <= 0) {
                $this->warnings[] = "Time entry {$row->id} of {$row->started_at} skipped: it is still running or has no time.";

                continue;
            }

            $end = $start->addSeconds((int) $row->seconds);
            $kind = TimerKind::tryFrom($row->type);
            $session = null;

            if ($kind !== null) {
                $blockStart = $this->time($row->pomodoro_started_at ?? null) ?? $start;
                $key = $kind->value.$blockStart->getTimestamp();
                $session = $sessions[$key] ??= $this->user->timerSessions()->create([
                    'kind' => $kind,
                    'planned_seconds' => $kind === TimerKind::Pomodoro ? Timer::WORK_SECONDS : null,
                    'started_at' => $blockStart,
                    'ended_at' => $end,
                ]);

                if ($session->ended_at < $end) {
                    $session->update(['ended_at' => $end]);
                }
            }

            $this->entry($tasks[$row->task_id]['task'], $start, $end, $session);
            $this->counts['time entries']++;
        }
    }

    /** @param  array<int, array{task: Task, row: stdClass}>  $tasks */
    private function remainders(array $tasks): void
    {
        $spent = $this->user->timeEntries()->toBase()
            ->groupBy('task_id')->selectRaw('task_id, sum(seconds) as seconds')->pluck('seconds', 'task_id');
        $days = [];

        foreach ($tasks as ['task' => $task, 'row' => $row]) {
            $seconds = (int) $row->total_seconds_spent - (int) ($spent[$task->id] ?? 0);

            if ($seconds > 0) {
                $date = $this->day($row)->toDateString();
                $days[$date][] = [$task, $seconds];
                $this->madeUp[$date] = ($this->madeUp[$date] ?? 0) + $seconds;
            }
        }

        foreach ($days as $date => $entries) {
            // One after another, starting earlier when the day is long.
            $offset = max(0, min(self::DAY_START_SECONDS, self::DAY_SECONDS - $this->madeUp[$date]));

            foreach ($entries as [$task, $seconds]) {
                // Always on the card's own day, because that is where reports count it.
                $start = CarbonImmutable::parse($date, $this->userTimezone)
                    ->setTime(0, 0, min($offset, self::DAY_SECONDS - 60))->utc();
                $this->entry($task, $start, $start->addSeconds($seconds));
                $offset += $seconds;
                $this->counts['entries made up from totals']++;
            }
        }
    }

    private function breaks(): void
    {
        foreach ($this->rows('break_sessions') as $row) {
            $start = $this->time($row->started_at);
            $end = $this->time($row->ended_at);

            if ($start && $end && $end >= $start) {
                $this->user->timerSessions()->create([
                    'kind' => TimerKind::Break,
                    'planned_seconds' => $row->seconds,
                    'started_at' => $start,
                    'ended_at' => $end,
                ]);
                $this->counts['breaks']++;
            }
        }
    }

    /** The old dashboard took the highest value when a date was there twice. */
    private function estimates(): void
    {
        $days = $this->rows('estimates')->groupBy(fn (stdClass $row) => substr($row->date, 0, 10));

        foreach ($days as $date => $rows) {
            $this->user->estimates()->updateOrCreate(
                ['date' => $date],
                ['seconds' => min(self::DAY_SECONDS, (int) $rows->max('estimated_seconds'))],
            );
            $this->counts['planned days']++;
        }
    }

    private function entry(Task $task, CarbonImmutable $start, CarbonImmutable $end, ?TimerSession $session = null): void
    {
        $entry = new TimeEntry([
            'task_id' => $task->id,
            'timer_session_id' => $session?->id,
            'started_at' => $start,
            'ended_at' => $end,
        ]);
        $entry->user_id = $this->user->id;
        $entry->save();
    }

    /** @return Collection<int, stdClass> Empty when the old app is too old to have the table. */
    private function rows(string $table): Collection
    {
        return $this->source->getSchemaBuilder()->hasTable($table)
            ? $this->source->table($table)->orderBy('id')->get()
            : new Collection;
    }

    private function color(?string $color): ?TaskColor
    {
        $color = strtolower((string) $color);

        return $this->colors[$color] ?? TaskColor::tryFrom($color);
    }

    private function isRenamed(?string $color): bool
    {
        return isset($this->colors[strtolower((string) $color)]);
    }

    /** The card's date on the user's calendar. */
    private function day(stdClass $row): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($row->date ?? $row->created_at, 0, 10), $this->userTimezone);
    }

    private function time(?string $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        $time = CarbonImmutable::parse($value, $this->timezone);

        if ($this->until && $time >= $this->until) {
            $time = CarbonImmutable::parse($value, $this->userTimezone);
        }

        return $time->utc();
    }
}
