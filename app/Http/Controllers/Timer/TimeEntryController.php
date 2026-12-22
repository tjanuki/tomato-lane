<?php

namespace App\Http\Controllers\Timer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Timer\SaveTimeEntryRequest;
use App\Http\Requests\Timer\TimeLogRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Timer\TimeLog;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimeEntryController extends Controller
{
    public function __construct(private readonly TimeLog $log) {}

    public function index(TimeLogRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return response()->json([
            'today' => CarbonImmutable::now(config()->string('app.user_timezone'))->toDateString(),
            'entries' => $this->log->entries($user, ...$request->filters()),
        ]);
    }

    public function export(TimeLogRequest $request, #[CurrentUser] User $user): StreamedResponse
    {
        $rows = $this->log->exportRows($user, ...$request->filters());

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');

            if ($file) {
                foreach ($rows as $row) {
                    fputcsv($file, $row, escape: '');
                }
            }
        }, 'tasks_export.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(SaveTimeEntryRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        return $this->save($request, $user, null);
    }

    public function update(SaveTimeEntryRequest $request, #[CurrentUser] User $user, TimeEntry $timeEntry): RedirectResponse
    {
        Gate::authorize('update', $timeEntry);

        return $this->save($request, $user, $timeEntry);
    }

    public function destroy(#[CurrentUser] User $user, TimeEntry $timeEntry): RedirectResponse
    {
        Gate::authorize('delete', $timeEntry);

        $this->log->delete($user, $timeEntry);

        return back();
    }

    private function save(SaveTimeEntryRequest $request, User $user, ?TimeEntry $entry): RedirectResponse
    {
        $this->log->save(
            $user,
            $entry,
            $request->task(),
            $request->string('date')->value(),
            $request->string('from')->value(),
            $request->string('to')->value(),
        );

        return back();
    }
}
