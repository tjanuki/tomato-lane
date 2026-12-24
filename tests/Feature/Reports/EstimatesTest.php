<?php

use App\Enums\TaskColor;
use App\Models\Task;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 14:00 in Vancouver.
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = userWithBoard();
    $this->actingAs($this->user);
});

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('estimates.index'))->assertRedirect(route('login'));
});

it('shows the full weeks of the chosen month', function () {
    $this->get(route('estimates.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
        ->component('Estimates')
        ->where('today', '2026-07-21')
        ->where('month', '2026-12')
        ->has('days', 35)
        ->where('days.0.date', '2026-11-30')
        ->where('days.34.date', '2027-01-03'));
});

it('shows this month unless a real month is asked for', function (array $query) {
    $this->get(route('estimates.index', $query))->assertInertia(fn (Assert $page) => $page->where('month', '2026-07'));
})->with([[[]], [['month' => 'soon']], [['month' => '2026-13']]]);

it('counts everything from the first to the last moment of those weeks', function () {
    $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Blue, 'is_default' => true]);
    $task = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Blue]);
    foreach (['2026-06-28' => 1, '2026-06-29' => 2, '2026-08-02' => 3, '2026-08-03' => 4] as $date => $hours) {
        $this->user->estimates()->create(['date' => $date, 'seconds' => $hours * 3600]);
    }
    spend($task, '2026-06-28 23:59', 0.01);
    spend($task, '2026-06-29 00:00', 1);
    spend($task, '2026-08-02 23:59', 2);
    spend($task, '2026-08-03 02:00', 4);

    $this->get(route('estimates.index', ['month' => '2026-07']))->assertInertia(fn (Assert $page) => $page
        ->has('days', 35)
        ->where('days.0', ['date' => '2026-06-29', 'planned' => 7200, 'spent' => 3600])
        ->where('days.34', ['date' => '2026-08-02', 'planned' => 10800, 'spent' => 7200]));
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
