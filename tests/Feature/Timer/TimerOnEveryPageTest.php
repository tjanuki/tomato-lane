<?php

use App\Enums\TaskColor;
use App\Models\Task;
use App\Timer\Timer;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 14:00 in Vancouver.
    $this->travelTo('2026-07-21 21:00:00');
    $this->user = userWithBoard();
    $this->task = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['name' => 'Write report', 'color' => TaskColor::Blue]);
});

it('sends the running timer with its card to every page', function (string $page) {
    app(Timer::class)->start($this->user, $this->task);

    $this->actingAs($this->user)->get(route($page))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('timer.session.kind', 'pomodoro')
        ->where('timer.session.taskId', $this->task->id)
        ->where('timer.tasks', [['id' => $this->task->id, 'name' => 'Write report', 'color' => 'blue']])
        ->has('palette.blue')
        ->missing('cards'));
})->with(['board', 'dashboard', 'estimates.index', 'tasks.index', 'profile.edit', 'appearance.edit']);

it('sends nothing to guests', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('timer', null)->where('palette', null));
});

it('stops from another page and goes back there', function () {
    app(Timer::class)->start($this->user, $this->task);
    $this->travel(10)->minutes();

    $this->actingAs($this->user)->from(route('dashboard'))->delete(route('timer.stop'))->assertRedirect(route('dashboard'));

    expect($this->task->timeEntries()->sole()->seconds)->toBe(600);
});
