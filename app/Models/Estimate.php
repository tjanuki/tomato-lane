<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The working time planned for one day on the user's calendar.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $date
 * @property int $seconds
 */
#[Fillable(['date', 'seconds'])]
class Estimate extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date:Y-m-d',
        ];
    }
}
