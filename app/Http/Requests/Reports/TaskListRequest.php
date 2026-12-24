<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Timer\TimeLogRequest;
use Carbon\CarbonImmutable;

/** The days of the task list: the current month unless others are given. */
class TaskListRequest extends TimeLogRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->filled('from') && ! $this->filled('to')) {
            $today = CarbonImmutable::now(config()->string('app.user_timezone'));

            $this->merge([
                'from' => $today->startOfMonth()->toDateString(),
                'to' => $today->endOfMonth()->toDateString(),
            ]);
        }
    }
}
