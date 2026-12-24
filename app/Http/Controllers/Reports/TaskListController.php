<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\TaskListRequest;
use App\Models\User;
use App\Timer\TimeLog;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class TaskListController extends Controller
{
    /**
     * The time spent per day and card. The page gets the entries themselves, so
     * that it can group, filter, sort and open a row without asking again.
     */
    public function __invoke(TaskListRequest $request, #[CurrentUser] User $user, TimeLog $log): Response
    {
        return Inertia::render('Tasks', [
            'from' => $request->input('from'),
            'to' => $request->input('to'),
            'today' => CarbonImmutable::now(config()->string('app.user_timezone'))->toDateString(),
            'entries' => $log->entries($user, $request->filter()),
        ]);
    }
}
