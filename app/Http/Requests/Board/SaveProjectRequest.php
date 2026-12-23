<?php

namespace App\Http\Requests\Board;

use App\Enums\TaskColor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProjectRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // The colour is what links cards to the project.
            'color' => [
                'required',
                Rule::enum(TaskColor::class),
                Rule::unique('projects')->where('user_id', $this->user()?->id)->ignore($this->route('project')),
            ],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter a name.',
            'color.required' => 'Pick a color.',
            'color.unique' => 'Another project already uses that color.',
        ];
    }
}
