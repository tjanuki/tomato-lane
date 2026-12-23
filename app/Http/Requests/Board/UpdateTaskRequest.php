<?php

namespace App\Http\Requests\Board;

use App\Enums\TaskColor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    /**
     * Only the fields that are sent change.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'color' => ['sometimes', 'required', Rule::enum(TaskColor::class)],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
