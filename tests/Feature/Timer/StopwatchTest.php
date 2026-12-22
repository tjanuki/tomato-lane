<?php

use App\Models\Task;
use App\Models\TimerSession;
use App\Timer\Timer;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->travelTo('2026-12-22 18:00:00');
    $this->user = userWithBoard();
    $this->task = Task::factory()->in(boardColumn($this->user, 'Today'))->create();
    $this->other = Task::factory()->in(boardColumn($this->user, 'Today'), 1)->create();
    $this->actingAs($this->user);
});

it('runs without an end and never counts as a pomodoro', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id, 'kind' => 'stopwatch'])->assertSessionHasNoErrors();

    $session = app(Timer::class)->snapshot($this->user)['session'];
    expect($session['kind'])->toBe('stopwatch')->and($session['plannedSeconds'])->toBeNull();

    $this->travel(90)->minutes();
    $this->post(route('timer.take-break'));
    expect(TimerSession::query()->sole()->ended_at)->toBeNull();

    $this->delete(route('timer.stop'));

    $today = app(Timer::class)->snapshot($this->user)['today'];
    expect($today['seconds'])->toBe(5400)->and($today['pomodoros'])->toBe(0);
});

it('switches task without resetting', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id, 'kind' => 'stopwatch']);
    $this->travel(5)->minutes();
    $this->put(route('timer.switch-task'), ['task_id' => $this->other->id]);

    expect(app(Timer::class)->snapshot($this->user)['session'])
        ->taskId->toBe($this->other->id)
        ->startedAt->toBe('2026-12-22T18:00:00Z');
});

it('replaces a running pomodoro and logs it', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(10)->minutes();
    $this->post(route('timer.start'), ['task_id' => $this->task->id, 'kind' => 'stopwatch']);

    $snapshot = app(Timer::class)->snapshot($this->user);
    expect($snapshot['session']['kind'])->toBe('stopwatch')->and($snapshot['today']['seconds'])->toBe(600);
});

it('switches a running pomodoro to a stopwatch and back without losing time', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(10)->minutes();
    $this->put(route('timer.switch-mode'), ['kind' => 'stopwatch'])->assertSessionHasNoErrors();

    $timer = app(Timer::class);
    expect($timer->snapshot($this->user)['session'])
        ->kind->toBe('stopwatch')
        ->plannedSeconds->toBeNull()
        ->startedAt->toBe('2026-12-22T18:00:00Z')
        ->taskStartedAt->toBe('2026-12-22T18:00:00Z');

    $this->travel(5)->minutes();
    $this->put(route('timer.switch-mode'), ['kind' => 'pomodoro']);
    $this->travel(10)->minutes();
    $this->post(route('timer.take-break'))->assertSessionHasNoErrors();

    $today = $timer->snapshot($this->user)['today'];
    expect($today['seconds'])->toBe(1500)
        ->and($today['pomodoros'])->toBe(1)
        ->and($today['entries'])->toHaveCount(1);
});

it('is due for a break at once when switched to a pomodoro after 25 minutes', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id, 'kind' => 'stopwatch']);
    $this->travel(40)->minutes();
    $this->put(route('timer.switch-mode'), ['kind' => 'pomodoro']);
    $this->post(route('timer.take-break'))->assertSessionHasNoErrors();

    $today = app(Timer::class)->snapshot($this->user)['today'];
    expect($today['seconds'])->toBe(2400)->and($today['pomodoros'])->toBe(1);
});

it('leaves a break and an idle timer alone when switching mode', function () {
    $this->put(route('timer.switch-mode'), ['kind' => 'stopwatch'])->assertRedirect();
    expect(TimerSession::query()->count())->toBe(0);

    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(25)->minutes();
    $this->post(route('timer.take-break'));
    $this->put(route('timer.switch-mode'), ['kind' => 'stopwatch']);
    $this->put(route('timer.switch-mode'), ['kind' => 'break'])->assertSessionHasErrors('kind');

    expect(app(Timer::class)->snapshot($this->user)['session']['kind'])->toBe('break');
});

it('cannot be started as a break', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id, 'kind' => 'break'])->assertSessionHasErrors('kind');
});

it('has no planned length in the database', function () {
    $this->user->timerSessions()->create(['kind' => 'stopwatch', 'planned_seconds' => 1500, 'started_at' => now()]);
})->throws(QueryException::class, 'timer_sessions_stopwatch_check');
