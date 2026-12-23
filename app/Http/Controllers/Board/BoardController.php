<?php

namespace App\Http\Controllers\Board;

use App\Enums\TaskColor;
use App\Http\Controllers\Controller;
use App\Models\Column;
use App\Models\Project;
use App\Models\SubTask;
use App\Models\Task;
use App\Models\User;
use App\Timer\Timer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardController extends Controller
{
    /** Cards completed longer ago stay off the board until asked for. */
    private const DONE_DAYS = 30;

    public function show(Request $request, Timer $timer): Response
    {
        /** @var User $user */
        $user = $request->user();

        // Only cards in Done have a completion time.
        $doneSince = $request->query('done') === 'all'
            ? null
            : CarbonImmutable::now(config()->string('app.user_timezone'))->startOfDay()->subDays(self::DONE_DAYS)->utc();

        $columns = $user->columns()->with([
            'tasks' => fn (Relation $tasks) => $tasks
                ->withSum('timeEntries as seconds_spent', 'seconds')
                ->when($doneSince, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereNull('completed_at')
                    ->orWhere('completed_at', '>=', $doneSince))),
            'tasks.subTasks',
        ])->get();
        $projects = $user->projects()->orderBy('name')->get();
        $names = $projects->mapWithKeys(fn (Project $project) => [$project->color->value => $project->name]);

        return Inertia::render('Board', [
            'board' => $columns->map(fn (Column $column) => $this->column($column))->values(),
            'palette' => collect(TaskColor::cases())->mapWithKeys(fn (TaskColor $color) => [
                $color->value => [
                    ...$color->tint(),
                    'project' => $names->get($color->value),
                ],
            ]),
            'projects' => $projects->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'color' => $project->color->value,
                'isDefault' => $project->is_default,
            ])->values(),
            'olderDone' => $doneSince ? $user->tasks()->where('completed_at', '<', $doneSince)->count() : 0,
            'defaultColor' => self::defaultColor($user)->value,
            'timezone' => config('app.user_timezone'),
            'timer' => fn () => $timer->snapshot($user),
        ]);
    }

    /**
     * @return array{id: int, name: string, kind: string, wipLimit: int|null, tasks: list<array{id: int, name: string, description: string|null, color: string, completedAt: string|null, secondsSpent: int, subTasks: list<array{id: int, name: string, finished: bool}>}>}
     */
    private function column(Column $column): array
    {
        return [
            'id' => $column->id,
            'name' => $column->name,
            'kind' => $column->kind->value,
            'wipLimit' => $column->wip_limit,
            'tasks' => array_values($column->tasks->map(fn (Task $task) => $this->task($task))->all()),
        ];
    }

    /**
     * @return array{id: int, name: string, description: string|null, color: string, completedAt: string|null, secondsSpent: int, subTasks: list<array{id: int, name: string, finished: bool}>}
     */
    private function task(Task $task): array
    {
        return [
            'id' => $task->id,
            'name' => $task->name,
            'description' => $task->description,
            'color' => $task->color->value,
            'completedAt' => $task->completed_at?->toIso8601ZuluString(),
            'secondsSpent' => (int) $task->seconds_spent,
            'subTasks' => array_values($task->subTasks->map(fn (SubTask $subTask) => [
                'id' => $subTask->id,
                'name' => $subTask->name,
                'finished' => $subTask->finished,
            ])->all()),
        ];
    }

    /** The colour of the user's first project by name, or white. */
    public static function defaultColor(User $user): TaskColor
    {
        return $user->projects()->orderBy('name')->first()->color ?? TaskColor::White;
    }
}
