<?php

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimerSession;
use App\Timer\Timer;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    // Tuesday 14:00 in Vancouver. In summer, because older timezone data still
    // has Vancouver changing its clocks in winter.
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = userWithBoard();
    $this->task = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['name' => 'Write report']);
    $this->other = Task::factory()->in(boardColumn($this->user, 'Today'), 1)->create(['name' => 'Fix, "quoted"']);
    $this->actingAs($this->user);
});

/** Add time by hand, on the Vancouver clock. */
function addTime(Task $task, string $from, string $to, string $date = '2026-07-21'): TestResponse
{
    return test()->post(route('time-entries.store'), ['task_id' => $task->id, 'date' => $date, 'from' => $from, 'to' => $to]);
}

/** @return array<int, array<string, mixed>> */
function logEntries(array $filters = []): array
{
    return test()->getJson(route('time-entries.index', $filters))->assertOk()->json('entries');
}

it('adds time by hand on the user\'s clock', function () {
    addTime($this->task, '09:30', '10:00')->assertSessionHasNoErrors();

    expect(logEntries())->toHaveCount(1)
        ->and(logEntries()[0])->toMatchArray([
            'taskName' => 'Write report',
            'date' => '2026-07-21',
            'from' => '09:30',
            'to' => '10:00',
            'seconds' => 1800,
            'type' => 'manual',
            'sessionId' => null,
            'completed' => false,
        ])
        ->and(TimeEntry::query()->sole()->started_at->toIso8601ZuluString())->toBe('2026-07-21T16:30:00Z')
        ->and(app(Timer::class)->snapshot($this->user)['today']['seconds'])->toBe(1800);
});

it('reads a "to" before "from" as the next day', function () {
    addTime($this->task, '23:30', '00:15', '2026-07-19')->assertSessionHasNoErrors();

    expect(TimeEntry::query()->sole()->seconds)->toBe(45 * 60);
});

it('rejects impossible times', function (array $input, string $field, string $message) {
    $this->post(route('time-entries.store'), [
        'task_id' => $this->task->id, 'date' => '2026-07-21', 'from' => '09:00', 'to' => '10:00', ...$input,
    ])->assertSessionHasErrors([$field => $message]);

    expect(TimeEntry::query()->count())->toBe(0);
})->with([
    'no task' => [['task_id' => null], 'task_id', 'Choose a task.'],
    'bad date' => [['date' => '2026-02-30'], 'date', 'Enter a valid date.'],
    'bad time' => [['from' => '25:65'], 'from', 'Enter a valid time.'],
    'no length' => [['to' => '09:00'], 'to', 'The "To" time must be after the "From" time.'],
    'later today' => [['to' => '14:01'], 'to', "The time can't be in the future."],
    'tomorrow' => [['date' => '2026-07-22'], 'to', "The time can't be in the future."],
]);

it('rejects overlapping time but allows entries to touch', function () {
    addTime($this->task, '09:00', '10:00');

    addTime($this->other, '09:30', '10:30')->assertSessionHasErrors('from');
    addTime($this->other, '08:00', '11:00')->assertSessionHasErrors('from');
    addTime($this->other, '10:00', '10:30')->assertSessionHasNoErrors();
    addTime($this->other, '08:30', '09:00')->assertSessionHasNoErrors();
});

it('rejects time that overlaps the running timer', function () {
    app(Timer::class)->start($this->user, $this->task);
    $this->travel(20)->minutes();

    addTime($this->other, '14:05', '14:10')->assertSessionHasErrors('from');
    addTime($this->other, '13:30', '14:00')->assertSessionHasNoErrors();
});

it('fits an entry into the minute in which the previous one ended', function () {
    $this->user->timeEntries()->create(['task_id' => $this->task->id, 'started_at' => '2026-07-21 17:00:00+00', 'ended_at' => '2026-07-21 17:36:40+00']);

    addTime($this->other, '10:36', '11:00')->assertSessionHasNoErrors();

    expect(TimeEntry::query()->latest('id')->first()->started_at->toIso8601ZuluString())->toBe('2026-07-21T17:36:40Z');
});

it('edits an entry and keeps the seconds of times that did not change', function () {
    $entry = $this->user->timeEntries()->create(['task_id' => $this->task->id, 'started_at' => '2026-07-21 17:00:20+00', 'ended_at' => '2026-07-21 17:36:40+00']);
    $edit = fn (array $input) => $this->put(route('time-entries.update', $entry), ['task_id' => $this->other->id, 'date' => '2026-07-21', 'from' => '10:00', 'to' => '10:36', ...$input]);

    $edit([])->assertSessionHasNoErrors();
    expect($entry->refresh())->task_id->toBe($this->other->id)->seconds->toBe(36 * 60 + 20);

    $edit(['to' => '10:20'])->assertSessionHasNoErrors();
    expect($entry->refresh()->ended_at->toIso8601ZuluString())->toBe('2026-07-21T17:20:00Z')
        ->and($entry->started_at->toIso8601ZuluString())->toBe('2026-07-21T17:00:20Z');
});

it('does not edit a running entry', function () {
    app(Timer::class)->start($this->user, $this->task);

    $this->put(route('time-entries.update', TimeEntry::query()->sole()), ['task_id' => $this->task->id, 'date' => '2026-07-21', 'from' => '13:00', 'to' => '13:30'])
        ->assertSessionHasErrors('to');
});

it('deletes an entry together with its empty pomodoro', function () {
    app(Timer::class)->start($this->user, $this->task);
    $this->travel(25)->minutes();
    $this->delete(route('timer.stop'));
    expect(app(Timer::class)->snapshot($this->user)['today']['pomodoros'])->toBe(1);

    $this->delete(route('time-entries.destroy', TimeEntry::query()->sole()))->assertRedirect();

    expect(TimerSession::query()->count())->toBe(0)
        ->and(app(Timer::class)->snapshot($this->user)['today'])->toMatchArray(['seconds' => 0, 'pomodoros' => 0]);
});

it('stops the timer when the running entry is deleted, keeping earlier tasks', function () {
    $timer = app(Timer::class);
    $timer->start($this->user, $this->task);
    $this->travel(5)->minutes();
    $timer->switchTask($this->user, $this->other);
    $this->travel(5)->minutes();

    $this->delete(route('time-entries.destroy', TimeEntry::query()->whereNull('ended_at')->sole()));

    $snapshot = $timer->snapshot($this->user);
    expect($snapshot['session'])->toBeNull()->and($snapshot['today']['seconds'])->toBe(300);
});

it('lists finished time only, oldest first, with one session for a switched pomodoro', function () {
    $timer = app(Timer::class);
    $timer->start($this->user, $this->task);
    $this->travel(5)->minutes();
    $timer->switchTask($this->user, $this->other);
    $this->travel(20)->minutes();
    $timer->takeBreak($this->user);
    $timer->start($this->user, $this->task);

    $entries = logEntries();
    expect(array_column($entries, 'taskName'))->toBe(['Write report', 'Fix, "quoted"'])
        ->and(array_column($entries, 'completed'))->toBe([true, true])
        ->and($entries[0]['sessionId'])->toBe($entries[1]['sessionId'])
        ->and(logEntries(['task_id' => $this->other->id]))->toHaveCount(1);
});

it('filters by type and period on the user\'s calendar', function () {
    addTime($this->task, '09:00', '09:10');
    addTime($this->task, '00:10', '00:20', '2026-07-20'); // Monday
    addTime($this->task, '23:40', '23:50', '2026-07-19'); // Sunday
    addTime($this->task, '00:10', '00:20', '2026-07-13'); // Monday
    addTime($this->task, '23:40', '23:50', '2026-07-12'); // Sunday
    addTime($this->task, '09:00', '09:10', '2026-06-01');
    app(Timer::class)->start($this->user, $this->task);
    $this->travel(5)->minutes();
    app(Timer::class)->stop($this->user);

    $count = fn (array $filters) => count(logEntries($filters));
    expect($count(['period' => 'today']))->toBe(2)
        ->and($count(['period' => 'week']))->toBe(3)
        ->and($count(['period' => 'two-weeks']))->toBe(5)
        ->and($count(['period' => 'month']))->toBe(6)
        ->and($count(['period' => 'two-months']))->toBe(7)
        ->and($count(['period' => 'all']))->toBe(7)
        ->and($count(['type' => 'manual']))->toBe(6)
        ->and($count(['type' => 'pomodoro']))->toBe(1)
        ->and($count(['type' => 'stopwatch']))->toBe(0);
});

it('exports hours per day and task in the format of the weekly report', function () {
    addTime($this->task, '09:00', '10:30', '2026-07-20');
    addTime($this->task, '09:00', '09:30');
    addTime($this->other, '09:30', '10:30');
    addTime($this->task, '10:30', '11:15');

    $response = $this->get(route('time-entries.export', ['period' => 'month']))->assertOk()->assertDownload('tasks_export.csv');

    expect($response->streamedContent())->toBe(<<<'CSV'
        Date,"Task Name","Spent (Hours)"
        2026-07-21,"Write report",1.3
        2026-07-21,"Fix, ""quoted""",1.0
        2026-07-20,"Write report",1.5
        Total,,3.8

        CSV);
});

it('keeps other users out', function () {
    $stranger = userWithBoard();
    $theirs = Task::factory()->in(boardColumn($stranger, 'Today'))->create();
    $entry = $stranger->timeEntries()->create(['task_id' => $theirs->id, 'started_at' => '2026-07-21 17:00:00+00', 'ended_at' => '2026-07-21 17:30:00+00']);

    $valid = ['task_id' => $this->task->id, 'date' => '2026-07-21', 'from' => '09:00', 'to' => '09:30'];
    $this->put(route('time-entries.update', $entry), $valid)->assertForbidden();
    $this->delete(route('time-entries.destroy', $entry))->assertForbidden();
    addTime($theirs, '09:00', '09:30')->assertSessionHasErrors('task_id');

    expect(logEntries())->toBe([])->and(logEntries(['task_id' => $theirs->id]))->toBe([]);

    // Their time does not block mine.
    addTime($this->task, '10:00', '10:30')->assertSessionHasNoErrors();
});

it('filters by days, both included, on the user\'s calendar', function () {
    addTime($this->task, '23:40', '23:50', '2026-06-30');
    addTime($this->task, '00:10', '00:20', '2026-07-01');
    addTime($this->task, '23:40', '23:50', '2026-07-15');
    addTime($this->task, '00:10', '00:20', '2026-07-16');

    expect(array_column(logEntries(['from' => '2026-07-01', 'to' => '2026-07-15']), 'date'))->toBe(['2026-07-01', '2026-07-15'])
        ->and(logEntries(['from' => '2026-07-15']))->toHaveCount(2)
        ->and(logEntries(['to' => '2026-06-30']))->toHaveCount(1);

    $this->getJson(route('time-entries.index', ['from' => 'July']))->assertUnprocessable();
});

it('exports only default projects when asked, for the weekly report', function () {
    $this->user->projects()->create(['name' => 'Client', 'color' => 'blue', 'is_default' => true]);
    $this->user->projects()->create(['name' => 'Health', 'color' => 'green']);
    userWithBoard()->projects()->create(['name' => 'Not mine', 'color' => 'green', 'is_default' => true]);
    $this->task->update(['color' => 'blue']);
    $this->other->update(['color' => 'green']);
    addTime($this->task, '09:00', '10:00');
    addTime($this->other, '10:00', '11:00');

    $csv = $this->get(route('time-entries.export', ['projects' => 'default']))->streamedContent();

    expect($csv)->toContain('Write report')->not->toContain('Fix')->toContain('Total,,1.0');
});
