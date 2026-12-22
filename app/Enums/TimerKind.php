<?php

namespace App\Enums;

enum TimerKind: string
{
    case Pomodoro = 'pomodoro';
    case Break = 'break';
}
