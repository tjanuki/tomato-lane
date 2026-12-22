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
 * @property-read Task $task
 * @property-read TimerSession|null $session Null when added by hand.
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

    /**
     * The date and times on the user's clock. The browser shows these as they
     * are: its own timezone data may be older than ours, and an hour's
     * difference would move an entry when it is edited.
     *
     * @return array{date: string, from: string, to: string|null}
     */
    public function wallClock(): array
    {
        $timezone = config()->string('app.user_timezone');
        $start = $this->started_at->setTimezone($timezone);

        return [
            'date' => $start->toDateString(),
            'from' => $start->format('H:i'),
            'to' => $this->ended_at?->setTimezone($timezone)->format('H:i'),
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<TimerSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TimerSession::class, 'timer_session_id');
    }
}
