<?php

namespace App\Models;

use App\Enums\TimerKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One run of the timer: a pomodoro, a stopwatch or a break. Running while ended_at is null.
 *
 * @property int $id
 * @property int $user_id
 * @property TimerKind $kind
 * @property int|null $planned_seconds Null for a stopwatch.
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 */
#[Fillable(['kind', 'planned_seconds', 'started_at', 'ended_at'])]
class TimerSession extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => TimerKind::class,
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TimeEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /**
     * Pomodoros that reached 00:00.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function completedPomodoros(Builder $query): void
    {
        $query->where('kind', TimerKind::Pomodoro)
            ->whereRaw("ended_at >= started_at + planned_seconds * interval '1 second'");
    }

    /** Whether this is a pomodoro that reached 00:00. */
    public function isCompletedPomodoro(): bool
    {
        return $this->kind === TimerKind::Pomodoro
            && $this->ended_at !== null
            && $this->started_at->diffInSeconds($this->ended_at) >= $this->planned_seconds;
    }
}
