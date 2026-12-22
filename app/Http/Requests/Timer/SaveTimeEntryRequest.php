<?php

namespace App\Http\Requests\Timer;

class SaveTimeEntryRequest extends TimerTaskRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'date' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'task_id.*' => 'Choose a task.',
            'date.*' => 'Enter a valid date.',
            'from.*' => 'Enter a valid time.',
            'to.*' => 'Enter a valid time.',
        ];
    }
}
