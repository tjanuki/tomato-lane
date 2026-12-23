<?php

namespace App\Http\Controllers\Board;

use App\Enums\ColumnKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Board\ReorderColumnsRequest;
use App\Http\Requests\Board\SaveColumnRequest;
use App\Models\Column;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ColumnController extends Controller
{
    /** New columns go to the right end of the board. */
    public function store(SaveColumnRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $user->columns()->create([
            ...$request->validated(),
            'kind' => ColumnKind::List,
            'position' => (int) $user->columns()->max('position') + 1,
        ]);

        return back();
    }

    public function update(SaveColumnRequest $request, Column $column): RedirectResponse
    {
        Gate::authorize('update', $column);

        $column->update($request->validated());

        return back();
    }

    public function reorder(ReorderColumnsRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user) {
            foreach ($request->orderedIds() as $position => $id) {
                $user->columns()->whereKey($id)->update(['position' => $position]);
            }
        });

        return back();
    }

    public function destroy(Column $column): RedirectResponse
    {
        Gate::authorize('delete', $column);

        if ($column->isDone()) {
            throw ValidationException::withMessages(['column' => 'The Done column cannot be deleted.']);
        }

        if ($column->tasks()->exists()) {
            throw ValidationException::withMessages(['column' => 'Move or delete the cards in this column first.']);
        }

        $column->delete();

        return back();
    }
}
