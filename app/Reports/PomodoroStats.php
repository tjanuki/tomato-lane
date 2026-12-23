<?php

namespace App\Reports;

use App\Enums\StatsPeriod;
use App\Models\TimerSession;
use App\Models\User;
use Carbon\CarbonImmutable;

class PomodoroStats
{
    /**
     * Pomodoros that reached 00:00, per day. Days without any are left out.
     *
     * @return array{from: string, to: string, days: object}
     */
    public function perDay(User $user, StatsPeriod $period): array
    {
        $timezone = config()->string('app.user_timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $from = $period->firstDay($today);

        $days = $user->timerSessions()
            ->completedPomodoros()
            ->where('started_at', '>=', $from->utc())
            ->get()
            ->countBy(fn (TimerSession $session) => $session->started_at->setTimezone($timezone)->toDateString());

        return [
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            // An object, so that no pomodoros at all is {} and not [].
            'days' => (object) $days->all(),
        ];
    }
}
