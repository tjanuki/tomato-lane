<?php

namespace App\Http\Requests\Timer;

use App\Enums\TimerKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SwitchModeRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(TimerKind::class)->except(TimerKind::Break)],
        ];
    }

    public function kind(): TimerKind
    {
        return TimerKind::from($this->string('kind')->value());
    }
}
