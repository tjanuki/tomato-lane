<?php

namespace App\Http\Controllers\Board;

use App\Http\Controllers\Controller;
use App\Http\Requests\Board\SaveProjectRequest;
use App\Models\Project;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function store(SaveProjectRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $user->projects()->create($request->validated());

        return back();
    }

    /** A project that changes colour takes its cards along. */
    public function update(SaveProjectRequest $request, #[CurrentUser] User $user, Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        DB::transaction(function () use ($request, $user, $project) {
            $oldColor = $project->color;
            $project->update($request->validated());

            if ($project->color !== $oldColor) {
                $user->tasks()->where('color', $oldColor)->update(['color' => $project->color]);
            }
        });

        return back();
    }

    /** The cards keep their colour; they only lose the project's name. */
    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return back();
    }
}
