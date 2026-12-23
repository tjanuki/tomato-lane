<?php

namespace App\Http\Controllers\Board;

use App\Http\Controllers\Controller;
use App\Http\Requests\Board\StoreSubTaskRequest;
use App\Http\Requests\Board\UpdateSubTaskRequest;
use App\Models\SubTask;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class SubTaskController extends Controller
{
    public function store(StoreSubTaskRequest $request, Task $task): RedirectResponse
    {
        Gate::authorize('update', $task);

        $task->subTasks()->create($request->validated());

        return back();
    }

    public function update(UpdateSubTaskRequest $request, SubTask $subTask): RedirectResponse
    {
        Gate::authorize('update', $subTask);

        $subTask->update(['finished' => $request->boolean('finished')]);

        return back();
    }

    public function destroy(SubTask $subTask): RedirectResponse
    {
        Gate::authorize('delete', $subTask);

        $subTask->delete();

        return back();
    }
}
