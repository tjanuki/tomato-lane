<?php

use App\Enums\TimerKind;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function pomodoro(User $user, string $startedAt, int $minutes = 25, TimerKind $kind = TimerKind::Pomodoro): void
{
    $start = CarbonImmutable::parse($startedAt, 'America/Vancouver')->utc();
    $user->timerSessions()->create([
        'kind' => $kind,
        'planned_seconds' => $kind === TimerKind::Stopwatch ? null : 1500,
        'started_at' => $start,
        'ended_at' => $start->addMinutes($minutes),
    ]);
}

it('counts finished pomodoros per day of the user\'s calendar', function () {
    pomodoro($this->user, '2026-07-21 09:00');
    pomodoro($this->user, '2026-07-20 23:50');
    pomodoro($this->user, '2026-07-20 10:00');
    pomodoro($this->user, '2026-07-20 11:00', 24);
    pomodoro($this->user, '2026-07-20 12:00', 60, TimerKind::Stopwatch);
    pomodoro($this->user, '2026-07-20 13:00', 25, TimerKind::Break);
    pomodoro($this->user, '2026-06-22 00:00');
    pomodoro($this->user, '2026-06-21 23:59');
    pomodoro(User::factory()->create(), '2026-07-21 09:00');

    $this->getJson(route('pomodoro-stats'))->assertExactJson([
        'from' => '2026-06-22',
        'to' => '2026-07-21',
        'days' => ['2026-06-22' => 1, '2026-07-20' => 2, '2026-07-21' => 1],
    ]);
});

it('starts each period on the right day', function (string $period, string $from) {
    $this->getJson(route('pomodoro-stats', ['period' => $period]))->assertJson(['from' => $from, 'to' => '2026-07-21']);
})->with([
    ['7-days', '2026-07-15'],
    ['90-days', '2026-04-23'],
    ['this-month', '2026-07-01'],
    ['this-year', '2026-01-01'],
]);

it('sends an empty object without pomodoros', function () {
    expect($this->getJson(route('pomodoro-stats'))->content())->toContain('"days":{}');
    $this->getJson(route('pomodoro-stats', ['period' => 'ever']))->assertUnprocessable();
});
