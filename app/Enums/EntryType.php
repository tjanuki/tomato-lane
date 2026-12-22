<?php

namespace App\Enums;

/** How a time entry came about. Manual entries have no timer session. */
enum EntryType: string
{
    case Pomodoro = 'pomodoro';
    case Stopwatch = 'stopwatch';
    case Manual = 'manual';
}
