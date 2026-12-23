<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/** The periods of the pomodoro statistics. All of them end today. */
enum StatsPeriod: string
{
    case Week = '7-days';
    case Month = '30-days';
    case Quarter = '90-days';
    case ThisMonth = 'this-month';
    case ThisYear = 'this-year';

    /** The first day of the period, given today on the user's calendar. */
    public function firstDay(CarbonImmutable $today): CarbonImmutable
    {
        return match ($this) {
            self::Week => $today->subDays(6),
            self::Month => $today->subDays(29),
            self::Quarter => $today->subDays(89),
            self::ThisMonth => $today->startOfMonth(),
            self::ThisYear => $today->startOfYear(),
        };
    }
}
