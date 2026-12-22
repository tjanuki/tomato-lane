<?php

namespace App\Http\Requests\Timer;

use App\Enums\TimerKind;
use Illuminate\Validation\Rule;

class StartTimerRequest extends TimerTaskRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'kind' => ['nullable', Rule::enum(TimerKind::class)->except(TimerKind::Break)],
        ];
    }

    public function kind(): TimerKind
    {
        return $this->enum('kind', TimerKind::class) ?? TimerKind::Pomodoro;
    }
}
