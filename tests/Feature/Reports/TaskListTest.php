<?php

use App\Enums\TaskColor;
use App\Models\Task;
use App\Timer\Timer;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 14:00 in Vancouver.
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = userWithBoard();
    $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Blue, 'is_default' => true]);
    $this->client = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['name' => 'Client work', 'color' => TaskColor::Blue]);
    $this->health = Task::factory()->in(boardColumn($this->user, 'Today'), 1)->create(['name' => 'Run', 'color' => TaskColor::Green]);
    $this->actingAs($this->user);
});

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('tasks.index'))->assertRedirect(route('login'));
});

it('lists the finished time of this month, on the user\'s calendar', function () {
    spend($this->client, '2026-06-30 23:59', 1);
    spend($this->client, '2026-07-01 00:00', 1);
    spend($this->health, '2026-07-20 09:00', 0.5);
    app(Timer::class)->start($this->user, $this->client);

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Tasks')
        ->where('from', '2026-07-01')
        ->where('to', '2026-07-31')
        ->where('today', '2026-07-21')
        ->where('timer.utcOffset', -420)
        ->has('entries', 2)
        ->where('entries.0.date', '2026-07-01')
        ->where('entries.0.taskName', 'Client work')
        ->where('entries.0.seconds', 3600)
        ->where('entries.1.color', 'green')
        ->where('palette.blue.project', 'Client')
        ->where('palette.blue.isDefault', true)
        ->where('palette.green.isDefault', false)
        ->missing('cards'));
});

it('shows other days, both included, and rejects nonsense', function () {
    spend($this->client, '2026-06-09 23:00', 0.5);
    spend($this->client, '2026-06-10 09:00', 1);
    spend($this->client, '2026-06-12 23:00', 1);
    spend($this->client, '2026-06-13 09:00', 1);

    $this->get(route('tasks.index', ['from' => '2026-06-10', 'to' => '2026-06-12']))->assertInertia(fn (Assert $page) => $page
        ->where('from', '2026-06-10')
        ->where('to', '2026-06-12')
        ->has('entries', 2));
    $this->get(route('tasks.index', ['from' => '2026-06-12']))->assertInertia(fn (Assert $page) => $page
        ->where('to', null)
        ->has('entries', 2));

    $this->get(route('tasks.index', ['from' => 'June']))->assertSessionHasErrors('from');
});

it('leaves out what belongs to others', function () {
    $stranger = userWithBoard();
    spend(Task::factory()->in(boardColumn($stranger, 'Today'))->create(), '2026-07-20 09:00', 1);

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('entries', 0)
        ->reloadOnly('cards', fn (Assert $page) => $page
            ->where('cards', fn ($cards) => collect($cards)->flatMap(fn ($column) => $column['tasks'])->pluck('name')->all() === ['Client work', 'Run'])));
});

it('offers the cards that are on the board, without old finished ones', function () {
    $done = boardColumn($this->user, 'Done');
    Task::factory()->in($done)->create(['name' => 'Last week', 'completed_at' => now()->subWeek()]);
    Task::factory()->in($done, 1)->create(['name' => 'Last year', 'completed_at' => now()->subYear()]);

    $this->get(route('tasks.index'))->assertInertia(fn (Assert $page) => $page
        ->reloadOnly('cards', fn (Assert $page) => $page
            ->where('cards', fn ($cards) => collect($cards)->flatMap(fn ($column) => $column['tasks'])->pluck('name')->sort()->values()->all() === ['Client work', 'Last week', 'Run'])));
});

it('exports the cards of one project', function () {
    spend($this->client, '2026-07-20 09:00', 1);
    spend($this->health, '2026-07-20 10:00', 0.5);

    $csv = $this->get(route('time-entries.export', ['color' => 'green', 'from' => '2026-07-01', 'to' => '2026-07-31']))->streamedContent();

    expect($csv)->toContain('2026-07-20,Run,0.5')->not->toContain('Client work')->toContain('Total,,0.5');

    $this->getJson(route('time-entries.export', ['color' => 'teal']))->assertUnprocessable();
});
