<?php

namespace App\Http\Requests\Timer;

use App\Enums\EntryType;
use App\Enums\LogPeriod;
use App\Enums\TaskColor;
use App\Timer\LogFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TimeLogRequest extends FormRequest
{
    /**
     * Either a period or the days "from" and "to", both included.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::enum(LogPeriod::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::enum(EntryType::class)],
            'task_id' => ['nullable', 'integer'],
            'projects' => ['nullable', Rule::in(['default'])],
            'color' => ['nullable', Rule::enum(TaskColor::class)],
        ];
    }

    public function filter(): LogFilter
    {
        return new LogFilter(
            from: $this->day('from') ?? $this->enum('period', LogPeriod::class)?->start(),
            until: $this->day('to', 1),
            type: $this->enum('type', EntryType::class),
            taskId: $this->filled('task_id') ? $this->integer('task_id') : null,
            defaultProjects: $this->input('projects') === 'default',
            color: $this->enum('color', TaskColor::class),
        );
    }

    /** The start of a day on the user's calendar, in UTC. */
    private function day(string $key, int $daysLater = 0): ?CarbonImmutable
    {
        return $this->filled($key)
            ? CarbonImmutable::parse($this->string($key)->value(), config()->string('app.user_timezone'))->addDays($daysLater)->utc()
            : null;
    }
}
