<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** The periods of the timer log. All of them run until now. */
enum LogPeriod: string
{
    case Today = 'today';
    case Week = 'week';
    case TwoWeeks = 'two-weeks';
    case Month = 'month';
    case TwoMonths = 'two-months';
    case All = 'all';

    /** The first moment of the period on the user's calendar, in UTC. */
    public function start(): ?CarbonImmutable
    {
        $today = CarbonImmutable::now(config()->string('app.user_timezone'))->startOfDay();

        $start = match ($this) {
            self::Today => $today,
            self::Week => $today->startOfWeek(CarbonInterface::MONDAY),
            self::TwoWeeks => $today->startOfWeek(CarbonInterface::MONDAY)->subWeek(),
            self::Month => $today->startOfMonth(),
            self::TwoMonths => $today->startOfMonth()->subMonth(),
            self::All => null,
        };

        return $start?->utc();
    }
}
