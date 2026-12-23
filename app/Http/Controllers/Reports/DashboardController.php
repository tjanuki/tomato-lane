<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Reports\WorkReport;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, #[CurrentUser] User $user): Response
    {
        $report = new WorkReport($user);

        $month = $request->string('month')->value();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : substr($report->today(), 0, 7);

        return Inertia::render('Dashboard', [
            'today' => $report->today(),
            'month' => $month,
            'hasDefaultProjects' => $report->hasDefaultProjects(),
            'periods' => $report->periods(),
            'week' => $report->weekDays(),
            'days' => $report->monthDays($month),
            'months' => $report->months(),
        ]);
    }
}
