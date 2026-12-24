<?php

namespace App\Board;

use App\Http\Controllers\Board\BoardController;
use App\Models\Column;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/** The cards on the board, to choose one from on the other pages. */
class CardChoices
{
    /** @return list<array{id: int, name: string, tasks: list<array{id: int, name: string}>}> */
    public static function of(User $user): array
    {
        $columns = $user->columns()->with(['tasks' => fn (Relation $tasks) => $tasks
            ->select(['id', 'column_id', 'name', 'position'])
            ->where(fn (Builder $query) => $query
                ->whereNull('completed_at')
                ->orWhere('completed_at', '>=', BoardController::doneSince())),
        ])->get();

        return array_values($columns->map(fn (Column $column) => [
            'id' => $column->id,
            'name' => $column->name,
            'tasks' => array_values($column->tasks->map(fn (Task $task) => ['id' => $task->id, 'name' => $task->name])->all()),
        ])->all());
    }
}
