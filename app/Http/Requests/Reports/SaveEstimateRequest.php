<?php

namespace App\Http\Requests\Reports;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveEstimateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:24', 'multiple_of:0.5'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['hours.*' => 'Enter hours from 0 to 24 in steps of 0.5.'];
    }
}
