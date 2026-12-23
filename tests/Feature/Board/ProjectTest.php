<?php

use App\Enums\TaskColor;
use App\Models\Project;
use App\Models\Task;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = userWithBoard();
    $this->actingAs($this->user);
});

it('adds a project and lists it by name', function () {
    $this->user->projects()->create(['name' => 'Zoo', 'color' => TaskColor::Red]);

    $this->post(route('projects.store'), ['name' => 'Client', 'color' => 'cyan', 'is_default' => true])->assertSessionHasNoErrors();

    $this->get(route('board'))->assertInertia(fn (Assert $page) => $page
        ->has('projects', 2)
        ->where('projects.0.name', 'Client')
        ->where('projects.0.isDefault', true)
        ->where('projects.1.isDefault', false)
        ->where('palette.cyan.project', 'Client'));
});

it('allows a color only once per user', function () {
    $project = $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Red]);
    userWithBoard()->projects()->create(['name' => 'Other user', 'color' => TaskColor::Green]);

    $this->post(route('projects.store'), ['name' => 'Second', 'color' => 'red', 'is_default' => false])
        ->assertSessionHasErrors(['color' => 'Another project already uses that color.']);
    $this->post(route('projects.store'), ['name' => 'Second', 'color' => 'green', 'is_default' => false])->assertSessionHasNoErrors();

    // Saving a project with its own color is fine.
    $this->put(route('projects.update', $project), ['name' => 'Renamed', 'color' => 'red', 'is_default' => true])->assertSessionHasNoErrors();
    expect($project->refresh())->name->toBe('Renamed')->is_default->toBeTrue();
});

it('takes the cards along when a project changes color', function () {
    $project = $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Red]);
    $mine = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Red]);
    $unrelated = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Blue]);
    $theirs = Task::factory()->in(boardColumn(userWithBoard(), 'Today'))->create(['color' => TaskColor::Red]);

    $this->put(route('projects.update', $project), ['name' => 'Client', 'color' => 'green', 'is_default' => false])->assertSessionHasNoErrors();

    expect($mine->refresh()->color)->toBe(TaskColor::Green)
        ->and($unrelated->refresh()->color)->toBe(TaskColor::Blue)
        ->and($theirs->refresh()->color)->toBe(TaskColor::Red);
});

it('keeps the cards and their color when a project is deleted', function () {
    $project = $this->user->projects()->create(['name' => 'Client', 'color' => TaskColor::Red]);
    $task = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['color' => TaskColor::Red]);

    $this->delete(route('projects.destroy', $project))->assertRedirect();

    expect(Project::query()->count())->toBe(0)->and($task->refresh()->color)->toBe(TaskColor::Red);
});

it('keeps other users out', function () {
    $project = userWithBoard()->projects()->create(['name' => 'Theirs', 'color' => TaskColor::Red]);

    $this->put(route('projects.update', $project), ['name' => 'Mine', 'color' => 'red', 'is_default' => false])->assertForbidden();
    $this->delete(route('projects.destroy', $project))->assertForbidden();

    expect($project->refresh()->name)->toBe('Theirs');
});
