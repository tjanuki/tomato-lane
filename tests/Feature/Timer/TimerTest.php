<?php

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimerSession;
use App\Models\User;
use App\Timer\Timer;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Late morning in Vancouver.
    $this->travelTo('2026-12-22 18:00:00');
    $this->user = userWithBoard();
    $this->task = Task::factory()->in(boardColumn($this->user, 'Today'))->create();
    $this->other = Task::factory()->in(boardColumn($this->user, 'Today'), 1)->create();
    $this->actingAs($this->user);
});

/** Run one full pomodoro and take the break after it. */
function finishPomodoro(Task $task): void
{
    test()->post(route('timer.start'), ['task_id' => $task->id]);
    test()->travel(25)->minutes();
    test()->post(route('timer.take-break'))->assertSessionHasNoErrors();
}

it('starts a pomodoro and shows it on the board', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id])->assertRedirect();
    $this->travel(2)->minutes();

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('timer.session.kind', 'pomodoro')
        ->where('timer.session.startedAt', '2026-12-22T18:00:00Z')
        ->where('timer.session.plannedSeconds', 1500)
        ->where('timer.session.taskId', $this->task->id)
        ->where('timer.today.seconds', 0)
        ->where('timer.today.entries.0.to', null)
        ->where('board.1.tasks.0.secondsSpent', 0));
});

it('logs the time when stopped, without counting a pomodoro', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(10)->minutes();
    $this->delete(route('timer.stop'))->assertRedirect();

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('timer.session', null)
        ->where('timer.lastTaskId', $this->task->id)
        ->where('timer.today.seconds', 600)
        ->where('timer.today.pomodoros', 0)
        ->where('board.1.tasks.0.secondsSpent', 600));
});

it('forgets a session stopped within twenty seconds', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(19)->seconds();
    $this->delete(route('timer.stop'));

    expect(TimerSession::query()->count())->toBe(0)
        ->and(TimeEntry::query()->count())->toBe(0);
});

it('keeps the countdown and splits the time when switching task', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(5)->minutes();
    $this->put(route('timer.switch-task'), ['task_id' => $this->other->id]);
    $this->travel(20)->minutes();

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('timer.session.startedAt', '2026-12-22T18:00:00Z')
        ->where('timer.session.taskId', $this->other->id)
        ->where('timer.session.taskStartedAt', '2026-12-22T18:05:00Z'));

    $this->post(route('timer.take-break'))->assertSessionHasNoErrors();

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('timer.today.pomodoros', 1)
        ->where('board.1.tasks.0.secondsSpent', 300)
        ->where('board.1.tasks.1.secondsSpent', 1200));
});

it('logs overtime and starts a five-minute break at 00:00', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(26)->minutes();
    $this->post(route('timer.take-break'));

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->where('timer.session.kind', 'break')
        ->where('timer.session.startedAt', '2026-12-22T18:26:00Z')
        ->where('timer.session.plannedSeconds', 300)
        ->where('timer.session.taskId', null)
        ->where('timer.lastTaskId', $this->task->id)
        ->where('timer.today.seconds', 26 * 60)
        ->where('timer.today.pomodoros', 1));
});

it('refuses a break before the pomodoro is finished', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(20)->minutes();

    $this->post(route('timer.take-break'))->assertSessionHasErrors('timer');

    expect(TimerSession::query()->sole()->ended_at)->toBeNull();
});

it('still counts the pomodoro when the browser clock is a little fast', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(25 * 60 - 2)->seconds();
    $this->post(route('timer.take-break'))->assertSessionHasNoErrors();

    expect(app(Timer::class)->snapshot($this->user)['today']['pomodoros'])->toBe(1);
});

it('makes every fourth break of the day a long one', function () {
    foreach ([300, 300, 300, 900, 300] as $seconds) {
        finishPomodoro($this->task);
        expect(TimerSession::query()->whereNull('ended_at')->sole()->planned_seconds)->toBe($seconds);
    }
});

it('starts the day\'s count and break cycle again after midnight in Vancouver', function () {
    finishPomodoro($this->task);
    finishPomodoro($this->task);
    finishPomodoro($this->task);

    // After midnight on 23 December in Vancouver.
    $this->travelTo('2026-12-23 08:30:00');

    $snapshot = app(Timer::class)->snapshot($this->user);
    expect($snapshot['today'])->toBe(['seconds' => 0, 'pomodoros' => 0, 'entries' => []])
        ->and($snapshot['nextBreakSeconds'])->toBe(300);
});

it('ends the break when the next pomodoro starts', function () {
    finishPomodoro($this->task);
    $this->travel(2)->minutes();
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);

    $break = TimerSession::query()->where('kind', 'break')->sole();
    expect($break->started_at->diffInSeconds($break->ended_at))->toEqual(120);
});

it('never records a break as longer than planned', function () {
    finishPomodoro($this->task);
    $this->travel(8)->hours();
    $this->delete(route('timer.end-break'));

    $break = TimerSession::query()->where('kind', 'break')->sole();
    expect($break->started_at->diffInSeconds($break->ended_at))->toEqual(300);
});

it('stops the timer when its card is deleted', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);
    $this->travel(5)->minutes();
    $this->delete(route('tasks.destroy', $this->task));

    expect(TimerSession::query()->whereNull('ended_at')->exists())->toBeFalse()
        ->and(TimeEntry::query()->count())->toBe(0);
});

it('ignores stop, switch and break when nothing is running', function () {
    $this->delete(route('timer.stop'))->assertRedirect();
    $this->put(route('timer.switch-task'), ['task_id' => $this->task->id])->assertRedirect();
    $this->post(route('timer.take-break'))->assertRedirect();
    $this->delete(route('timer.end-break'))->assertRedirect();

    expect(TimerSession::query()->count())->toBe(0);
});

it('rejects another user\'s task and hides their timer', function () {
    $stranger = userWithBoard();
    $theirs = Task::factory()->in(boardColumn($stranger, 'Today'))->create();
    app(Timer::class)->start($stranger, $theirs);

    $this->post(route('timer.start'), ['task_id' => $theirs->id])->assertSessionHasErrors('task_id');
    $this->delete(route('timer.stop'));

    expect(app(Timer::class)->snapshot($this->user)['session'])->toBeNull()
        ->and(app(Timer::class)->snapshot($stranger)['session'])->not->toBeNull();
});

it('allows only one running timer per user in the database', function () {
    foreach (range(1, 2) as $ignored) {
        $this->user->timerSessions()->create(['kind' => 'pomodoro', 'planned_seconds' => 1500, 'started_at' => now()]);
    }
})->throws(QueryException::class, 'timer_sessions_one_running_per_user');

it('deletes a user together with a running timer', function () {
    $this->post(route('timer.start'), ['task_id' => $this->task->id]);

    $this->user->delete();

    expect(User::query()->count())->toBe(0)->and(TimerSession::query()->count())->toBe(0);
});
