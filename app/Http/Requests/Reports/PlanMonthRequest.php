<?php

namespace App\Http\Requests\Reports;

use App\Models\User;
use App\Reports\MonthPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PlanMonthRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            // Hours by day name.
            'days' => ['array:'.implode(',', MonthPlan::DAYS)],
            'days.*' => ['nullable', 'numeric', 'min:0', 'max:24', 'multiple_of:0.5'],
            // Max hours by week, where 0 is the first week.
            'weekly' => ['array'],
            'weekly.*' => ['nullable', 'numeric', 'min:0', 'max:168', 'multiple_of:0.5'],
            'replace' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'days.*' => 'Enter hours from 0 to 24 in steps of 0.5.',
            'weekly.*' => 'Enter a weekly max from 0 to 168 hours in steps of 0.5.',
        ];
    }

    public function plan(User $user): MonthPlan
    {
        try {
            return new MonthPlan(
                $user,
                $this->string('month')->value(),
                $this->seconds('days'),
                $this->seconds('weekly'),
                $this->boolean('replace'),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['weekly' => $e->getMessage()]);
        }
    }

    /** @return array<int> Without the fields that were left empty. */
    private function seconds(string $key): array
    {
        return array_map(
            fn (mixed $hours) => (int) ((float) $hours * 3600),
            array_filter($this->array($key), fn (mixed $hours) => $hours !== null),
        );
    }
}
