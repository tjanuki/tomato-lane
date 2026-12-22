<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time spent on one task. Running while ended_at is null.
 *
 * @property int $id
 * @property int $user_id
 * @property int $task_id
 * @property int|null $timer_session_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $seconds Computed by the database.
 */
#[Fillable(['task_id', 'timer_session_id', 'started_at', 'ended_at'])]
class TimeEntry extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
