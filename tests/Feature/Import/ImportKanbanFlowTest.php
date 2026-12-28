<?php

use App\Enums\ColumnKind;
use App\Enums\TaskColor;
use App\Enums\TimerKind;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.connections.kanbanflow' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('kanbanflow');
    $this->old = DB::connection('kanbanflow');
    $schema = Schema::connection('kanbanflow');

    $schema->create('projects', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('color');
        $table->boolean('is_default')->default(false);
    });
    $schema->create('columns', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->integer('position');
        $table->string('type')->default('fixed');
        $table->integer('wip_limit')->nullable();
    });
    $schema->create('tasks', function (Blueprint $table) {
        $table->id();
        $table->string('kanbanflow_task_id')->nullable();
        $table->date('date')->nullable();
        $table->string('name');
        $table->text('description')->nullable();
        $table->string('color')->default('blue');
        $table->integer('board_column_id')->nullable();
        $table->integer('position')->default(0);
        $table->integer('total_seconds_spent')->default(0);
        $table->dateTime('completed_at')->nullable();
        $table->dateTime('created_at')->default('2026-07-01 09:00:00');
    });
    $schema->create('sub_tasks', function (Blueprint $table) {
        $table->id();
        $table->integer('task_id');
        $table->string('name');
        $table->boolean('finished');
    });
    $schema->create('time_entries', function (Blueprint $table) {
        $table->id();
        $table->integer('task_id');
        $table->string('type');
        $table->dateTime('started_at');
        $table->dateTime('ended_at')->nullable();
        $table->integer('seconds')->default(0);
        $table->dateTime('pomodoro_started_at')->nullable();
    });
    $schema->create('estimates', function (Blueprint $table) {
        $table->id();
        $table->date('date');
        $table->integer('estimated_seconds');
    });

    $this->user = userWithBoard();
    $this->import = fn (array $options = []) => $this->artisan('app:import-kanbanflow', ['email' => $this->user->email, ...$options]);
});

it('puts cards in the columns with the same name and creates the others', function () {
    $this->old->table('columns')->insert([
        ['id' => 1, 'name' => 'Waiting', 'position' => 0, 'type' => 'fixed', 'wip_limit' => null],
        ['id' => 2, 'name' => 'Today', 'position' => 1, 'type' => 'fixed', 'wip_limit' => 5],
        ['id' => 3, 'name' => 'Sunday', 'position' => 2, 'type' => 'day', 'wip_limit' => null],
    ]);
    $this->old->table('tasks')->insert([
        ['id' => 7, 'name' => 'Second', 'board_column_id' => 2, 'position' => 1, 'color' => 'teal', 'description' => null],
        ['id' => 8, 'name' => 'First', 'board_column_id' => 2, 'position' => 0, 'color' => 'red', 'description' => 'Text'],
    ]);
    $this->old->table('sub_tasks')->insert(['task_id' => 8, 'name' => 'Step', 'finished' => true]);

    ($this->import)()->expectsOutputToContain('unknown color "teal"')->assertSuccessful();

    expect($this->user->columns()->limit(4)->pluck('name')->all())->toBe(['Waiting', 'Today', 'Sunday', 'Templates'])
        ->and(boardColumn($this->user, 'Sunday')->kind)->toBe(ColumnKind::Day)
        ->and(boardColumn($this->user, 'Today')->wip_limit)->toBe(5);

    [$first, $second] = boardColumn($this->user, 'Today')->tasks()->get()->all();
    expect($first)->name->toBe('First')->description->toBe('Text')->color->toBe(TaskColor::Red)->completed_at->toBeNull()
        ->and($first->subTasks()->sole())->name->toBe('Step')->finished->toBeTrue()
        ->and($second->color)->toBe(TaskColor::White);
});

it('puts cards from the webhook in Done and makes up entries for their time', function () {
    $this->old->table('tasks')->insert([
        ['name' => 'A', 'date' => '2026-07-10', 'total_seconds_spent' => 3600],
        ['name' => 'B', 'date' => '2026-07-10', 'total_seconds_spent' => 1800],
        ['name' => 'Long', 'date' => '2026-07-11', 'total_seconds_spent' => 20 * 3600],
        ['name' => 'Impossible', 'date' => '2026-07-12', 'total_seconds_spent' => 30 * 3600],
        ['name' => 'After it', 'date' => '2026-07-12', 'total_seconds_spent' => 60],
    ]);

    ($this->import)()->expectsOutputToContain('Hours in the old app: 51.5. Hours here: 51.5.')->assertSuccessful();

    $entries = TimeEntry::query()->with('task')->orderBy('id')->get();
    expect($entries->map(fn (TimeEntry $entry) => [$entry->task->name, ...array_values($entry->wallClock())])->all())->toBe([
        ['A', '2026-07-10', '08:00', '09:00'],
        ['B', '2026-07-10', '09:00', '09:30'],
        ['Long', '2026-07-11', '04:00', '00:00'],
        ['Impossible', '2026-07-12', '00:00', '06:00'],
        ['After it', '2026-07-12', '23:59', '00:00'],
    ])
        ->and($entries->pluck('timer_session_id')->filter()->all())->toBe([])
        ->and(Task::query()->where('name', 'A')->sole())
        ->column_id->toBe(boardColumn($this->user, 'Done')->id)
        ->completed_at->toIso8601ZuluString()->toBe('2026-07-10T19:00:00Z');
});

it('makes up only the time that entries do not cover', function () {
    $this->old->table('tasks')->insert(['id' => 1, 'name' => 'A', 'date' => '2026-07-10', 'total_seconds_spent' => 3600]);
    $this->old->table('time_entries')->insert(['task_id' => 1, 'type' => 'manual', 'started_at' => '2026-07-10 10:00:00', 'ended_at' => '2026-07-10 10:20:00', 'seconds' => 1200]);

    ($this->import)()->assertSuccessful();

    expect(TimeEntry::query()->orderBy('id')->pluck('seconds')->all())->toBe([1200, 2400]);
});

it('joins the parts of a pomodoro and keeps the kinds of time', function () {
    $this->old->table('tasks')->insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
    $this->old->table('time_entries')->insert([
        ['task_id' => 1, 'type' => 'pomodoro', 'started_at' => '2026-07-10 10:00:00', 'ended_at' => '2026-07-10 10:10:00', 'seconds' => 600, 'pomodoro_started_at' => null],
        ['task_id' => 2, 'type' => 'pomodoro', 'started_at' => '2026-07-10 10:10:00', 'ended_at' => '2026-07-10 10:25:00', 'seconds' => 900, 'pomodoro_started_at' => '2026-07-10 10:00:00'],
        ['task_id' => 1, 'type' => 'stopwatch', 'started_at' => '2026-07-10 11:00:00', 'ended_at' => '2026-07-10 12:00:00', 'seconds' => 3600, 'pomodoro_started_at' => null],
        ['task_id' => 1, 'type' => 'manual', 'started_at' => '2026-07-10 13:00:00', 'ended_at' => '2026-07-10 14:00:00', 'seconds' => 3600, 'pomodoro_started_at' => null],
        ['task_id' => 1, 'type' => 'pomodoro', 'started_at' => '2026-07-10 15:00:00', 'ended_at' => null, 'seconds' => 0, 'pomodoro_started_at' => null],
    ]);

    ($this->import)()->expectsOutputToContain('still running')->assertSuccessful();

    [$pomodoro, $stopwatch] = $this->user->timerSessions()->orderBy('started_at')->get()->all();
    expect($this->user->timerSessions()->count())->toBe(2)
        ->and($pomodoro->isCompletedPomodoro())->toBeTrue()
        ->and($pomodoro->entries()->count())->toBe(2)
        ->and($stopwatch)->kind->toBe(TimerKind::Stopwatch)->planned_seconds->toBeNull()
        ->and($this->user->timeEntries()->whereNull('timer_session_id')->count())->toBe(1);
});

it('trusts the stored seconds over the end time', function () {
    $this->old->table('tasks')->insert(['id' => 1, 'name' => 'A', 'date' => '2026-07-10', 'total_seconds_spent' => 1500]);
    $this->old->table('time_entries')->insert([
        ['task_id' => 1, 'type' => 'pomodoro', 'started_at' => '2026-07-10 10:00:00', 'ended_at' => '2026-07-10 18:00:00', 'seconds' => 1500],
        // Left running overnight and never counted.
        ['task_id' => 1, 'type' => 'pomodoro', 'started_at' => '2026-07-10 19:00:00', 'ended_at' => '2026-07-11 11:00:00', 'seconds' => 0],
    ]);

    ($this->import)()->expectsOutputToContain('has no time')->assertSuccessful();

    expect(TimeEntry::query()->sole()->seconds)->toBe(1500);
});

it('reads the old times in the timezone they were written in', function () {
    $this->old->table('tasks')->insert(['id' => 1, 'name' => 'A']);
    $this->old->table('time_entries')->insert([
        ['task_id' => 1, 'type' => 'manual', 'started_at' => '2026-07-10 10:00:00', 'ended_at' => '2026-07-10 11:00:00', 'seconds' => 3600],
        ['task_id' => 1, 'type' => 'manual', 'started_at' => '2026-07-20 10:00:00', 'ended_at' => '2026-07-20 11:00:00', 'seconds' => 3600],
    ]);

    ($this->import)(['--timezone' => 'America/Toronto', '--until' => '2026-07-15 00:00+00'])->assertSuccessful();

    expect($this->user->timeEntries()->orderBy('started_at')->get()->map(fn (TimeEntry $entry) => $entry->started_at->toIso8601ZuluString())->all())
        ->toBe(['2026-07-10T14:00:00Z', '2026-07-20T17:00:00Z']);
});

it('imports projects and planned days', function () {
    $this->old->table('projects')->insert([
        ['name' => 'Client', 'color' => 'Blue', 'is_default' => true],
        ['name' => 'Same color', 'color' => 'blue', 'is_default' => false],
        ['name' => 'Odd', 'color' => 'teal', 'is_default' => false],
    ]);
    $this->old->table('estimates')->insert([
        ['date' => '2026-07-10', 'estimated_seconds' => 3600],
        ['date' => '2026-07-10', 'estimated_seconds' => 7200],
    ]);

    ($this->import)()->expectsOutputToContain('share a color')->assertSuccessful();

    expect($this->user->projects()->sole())->color->toBe(TaskColor::Blue)->is_default->toBeTrue()
        ->and($this->user->estimates()->sole()->seconds)->toBe(7200);
});

it('imports a color this app does not have as the one it is given', function () {
    $this->old->table('projects')->insert([
        ['name' => 'Client', 'color' => 'custom1', 'is_default' => true],
        ['name' => 'Had brown', 'color' => 'brown', 'is_default' => false],
        ['name' => 'Kept', 'color' => 'red', 'is_default' => false],
    ]);
    $this->old->table('tasks')->insert([['name' => 'A', 'color' => 'Custom1'], ['name' => 'B', 'color' => 'custom2']]);

    ($this->import)(['--color' => ['custom1:brown']])
        ->expectsOutputToContain('Project "Had brown" skipped: brown is "custom1" now.')
        ->expectsOutputToContain('Card "B" is white now')
        ->assertSuccessful();

    expect($this->user->projects()->orderBy('name')->get()->map(fn ($project) => [$project->name, $project->color, $project->is_default])->all())
        ->toBe([['Client', TaskColor::Brown, true], ['Kept', TaskColor::Red, false]])
        ->and(Task::query()->orderBy('name')->get()->map(fn (Task $task) => $task->color)->all())
        ->toBe([TaskColor::Brown, TaskColor::White]);
});

it('saves nothing on a dry run', function () {
    $this->old->table('tasks')->insert(['name' => 'A', 'total_seconds_spent' => 60]);

    ($this->import)(['--dry-run' => true])->expectsOutputToContain('nothing was saved')->assertSuccessful();

    expect(Task::query()->count())->toBe(0);
});

it('only replaces a board that is in use when told to', function () {
    $this->old->table('tasks')->insert(['name' => 'New', 'total_seconds_spent' => 60]);
    Task::factory()->in(boardColumn($this->user, 'Today'))->create(['name' => 'Existing']);
    $question = "Delete all 1 cards, 0 time entries, projects and planned days of {$this->user->email}?";

    ($this->import)()->expectsOutputToContain('already has 1 cards')->assertFailed();
    ($this->import)(['--replace' => true])->expectsConfirmation($question, 'no')->assertFailed();
    ($this->import)(['--replace' => true, '--dry-run' => true])->assertSuccessful();
    expect(Task::query()->pluck('name')->all())->toBe(['Existing']);

    ($this->import)(['--replace' => true])->expectsConfirmation($question, 'yes')->assertSuccessful();
    expect(Task::query()->pluck('name')->all())->toBe(['New']);
});

it('refuses unknown users, timezones and colors', function () {
    $this->artisan('app:import-kanbanflow', ['email' => 'nobody@example.com'])->assertFailed();
    ($this->import)(['--timezone' => 'Mars/Olympus'])->assertFailed();
    ($this->import)(['--color' => ['custom1:teal']])->expectsOutputToContain('--color takes old:new')->assertFailed();
    ($this->import)(['--color' => ['brown']])->assertFailed();
});
