<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SaveEstimateRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class EstimateController extends Controller
{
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
