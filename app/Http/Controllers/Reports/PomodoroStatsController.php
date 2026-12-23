<?php

namespace App\Http\Controllers\Reports;

use App\Enums\StatsPeriod;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Reports\PomodoroStats;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PomodoroStatsController extends Controller
{
    public function __invoke(Request $request, #[CurrentUser] User $user, PomodoroStats $stats): JsonResponse
    {
        $request->validate(['period' => ['nullable', Rule::enum(StatsPeriod::class)]]);

        return response()->json($stats->perDay($user, $request->enum('period', StatsPeriod::class) ?? StatsPeriod::Month));
    }
}
