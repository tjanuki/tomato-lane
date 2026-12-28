<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PlanMonthRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class MonthPlanController extends Controller
{
    /** What store() would do with the same input. */
    public function show(PlanMonthRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $plan = $request->plan($user);

        return response()->json(array_map(
            fn (array $week) => array_map(fn (string $date) => [
                'date' => $date,
                'planned' => $plan->secondsOn($date),
                'before' => $plan->existing[$date] ?? null,
            ], array_values($week)),
            $plan->weeks,
        ));
    }

    public function store(PlanMonthRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->plan($user)->save();

        return back();
    }
}
