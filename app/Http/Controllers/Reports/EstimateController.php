<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SaveEstimateRequest;
use App\Models\User;
use App\Reports\WorkReport;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EstimateController extends Controller
{
    /** The plan of one month, in full weeks. */
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $month = $request->string('month')->value();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
            ? $month
            : CarbonImmutable::now(config()->string('app.user_timezone'))->format('Y-m');
        $report = new WorkReport($user, $month);

        return Inertia::render('Estimates', [
            'today' => $report->today(),
            'month' => $month,
            'days' => $report->monthDays(),
        ]);
    }

    /** Plan a day. No hours means the day is not planned, which is not the same as 0. */
    public function update(SaveEstimateRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $date = $request->string('date')->value();

        if ($request->filled('hours')) {
            $user->estimates()->updateOrCreate(['date' => $date], ['seconds' => (int) ($request->float('hours') * 3600)]);
        } else {
            $user->estimates()->where('date', $date)->delete();
        }

        return back();
    }
}
