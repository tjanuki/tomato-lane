<?php

namespace App\Http\Requests\Timer;

use App\Models\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TimerTaskRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'task_id' => [
                'required',
                'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id),
            ],
        ];
    }

    public function task(): Task
    {
        return Task::query()->findOrFail($this->integer('task_id'));
    }
}
