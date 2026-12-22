<?php

namespace App\Models;

use App\Enums\TimerKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One countdown: a pomodoro or a break. Running while ended_at is null.
 *
 * @property int $id
 * @property int $user_id
 * @property TimerKind $kind
 * @property int $planned_seconds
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
}
