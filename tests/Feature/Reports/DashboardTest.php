<?php

use App\Enums\TaskColor;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 14:00 in Vancouver.
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = userWithBoard();
    $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Blue, 'is_default' => true]);
    $this->user->projects()->create(['name' => 'Health', 'color' => TaskColor::Green]);
    $this->client = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Blue]);
    $this->health = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Green]);
    $this->actingAs($this->user);
});

function spend(Task $task, string $startedAt, float $hours): void
{
    $task->user->timeEntries()->create([
        'task_id' => $task->id,
        'started_at' => $start = CarbonImmutable::parse($startedAt, 'America/Vancouver')->utc(),
        'ended_at' => $start->addSeconds((int) ($hours * 3600)),
    ]);
}

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('works for a user without anything', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('hasDefaultProjects', false)
        ->where('periods.0.planned', 0)
        ->has('week', 7)
        ->has('months', 0));
});

it('compares planned hours with the time spent on default projects', function () {
    foreach (['2026-07-01' => 4, '2026-07-20' => 6, '2026-07-21' => 6, '2026-07-26' => 1, '2026-07-27' => 5, '2026-08-01' => 9] as $date => $hours) {
        $this->user->estimates()->create(['date' => $date, 'seconds' => $hours * 3600]);
    }
    spend($this->client, '2026-07-02 09:00', 3);
    spend($this->client, '2026-07-19 23:30', 1); // Sunday, runs into Monday
    spend($this->client, '2026-07-20 00:10', 2);
    spend($this->client, '2026-07-21 09:00', 1.5);
    spend($this->health, '2026-07-21 12:00', 1);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('today', '2026-07-21')
        ->where('periods.0.planned', 6 * 3600)
        ->where('periods.0.spent', 5400)
        ->where('periods.1.planned', 13 * 3600)
        ->where('periods.1.spent', 12600)
        ->where('periods.2.planned', 22 * 3600)
        ->where('periods.2.spent', 27000)
        ->where('week.0', ['date' => '2026-07-20', 'planned' => 21600, 'spent' => 7200])
        ->where('week.2', ['date' => '2026-07-22', 'planned' => null, 'spent' => 0])
        ->has('months', 1)
        ->where('months.0', ['month' => '2026-07', 'planned' => 22 * 3600, 'spent' => 27000]));
});

it('splits the time over all projects, biggest first', function () {
    $unnamed = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Red]);
    spend($this->client, '2026-07-21 09:00', 1);
    spend($this->health, '2026-07-21 10:00', 2);
    spend($unnamed, '2026-07-21 12:00', 0.5);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('periods.0.projects', [
            ['color' => '#22c55e', 'name' => 'Health', 'isDefault' => false, 'seconds' => 7200],
            ['color' => '#3b9fd6', 'name' => 'Client', 'isDefault' => true, 'seconds' => 3600],
            ['color' => '#ef4444', 'name' => 'Red', 'isDefault' => false, 'seconds' => 1800],
        ]));
});

it('shows full weeks of the chosen month', function () {
    $this->get(route('dashboard', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-12')
        ->has('days', 35)
        ->where('days.0.date', '2026-11-30')
        ->where('days.34.date', '2027-01-03'));

    $this->get(route('dashboard', ['month' => 'soon']))->assertInertia(fn (Assert $page) => $page->where('month', '2026-07'));
});

it('plans a day, changes it and clears it', function () {
    $plan = fn (mixed $hours) => $this->put(route('estimates.update'), ['date' => '2026-07-22', 'hours' => $hours]);

    $plan(4.5)->assertSessionHasNoErrors();
    $plan(6)->assertSessionHasNoErrors();
    expect($this->user->estimates()->sole()->seconds)->toBe(21600);

    $plan(0);
    expect($this->user->estimates()->sole()->seconds)->toBe(0);

    $plan(null);
    expect($this->user->estimates()->count())->toBe(0);

    $plan(6.25)->assertSessionHasErrors('hours');
    $plan(25)->assertSessionHasErrors('hours');
    $plan(-1)->assertSessionHasErrors('hours');
});
