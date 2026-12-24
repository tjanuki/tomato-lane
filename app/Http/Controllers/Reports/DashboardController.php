<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Reports\WorkReport;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(#[CurrentUser] User $user): Response
    {
        $report = new WorkReport($user);

        return Inertia::render('Dashboard', [
            'today' => $report->today(),
            'hasDefaultProjects' => $report->hasDefaultProjects(),
            'periods' => $report->periods(),
            'week' => $report->weekDays(),
            'days' => $report->monthDays(),
            'months' => $report->months(),
        ]);
    }
}
