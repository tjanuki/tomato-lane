<?php

namespace App\Http\Requests\Timer;

use App\Enums\EntryType;
use App\Enums\LogPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TimeLogRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::enum(LogPeriod::class)],
            'type' => ['nullable', Rule::enum(EntryType::class)],
            'task_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array{LogPeriod, EntryType|null, int|null} */
    public function filters(): array
    {
        return [
            $this->enum('period', LogPeriod::class) ?? LogPeriod::All,
            $this->enum('type', EntryType::class),
            $this->filled('task_id') ? $this->integer('task_id') : null,
        ];
    }
}
