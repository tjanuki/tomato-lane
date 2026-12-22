<?php

namespace App\Enums;

enum TimerKind: string
{
    case Pomodoro = 'pomodoro';
    case Stopwatch = 'stopwatch';
    case Break = 'break';
}
