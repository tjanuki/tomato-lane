<?php

use App\Enums\TaskColor;
use App\Models\SubTask;
use App\Models\Task;

beforeEach(function () {
    $this->user = userWithBoard();
    $this->task = Task::factory()->in(boardColumn($this->user, 'Today'))->create(['name' => 'Old name', 'description' => 'Old text', 'color' => TaskColor::Blue]);
    $this->actingAs($this->user);
});

it('changes only the fields that are sent', function (array $input, array $expected) {
    $this->patch(route('tasks.update', $this->task), $input)->assertSessionHasNoErrors()->assertRedirect();

    expect($this->task->refresh()->only('name', 'description', 'color'))
        ->toBe([...['name' => 'Old name', 'description' => 'Old text', 'color' => TaskColor::Blue], ...$expected]);
})->with([
    'name' => [['name' => '  New name '], ['name' => 'New name']],
    'color' => [['color' => 'red'], ['color' => TaskColor::Red]],
    'description' => [['description' => "Two\nlines"], ['description' => "Two\nlines"]],
    'no description' => [['description' => ''], ['description' => null]],
]);

it('rejects an empty name and an unknown color', function () {
    $this->patch(route('tasks.update', $this->task), ['name' => ' ', 'color' => 'teal'])->assertSessionHasErrors(['name', 'color']);

    expect($this->task->refresh()->name)->toBe('Old name');
});

it('does not move the card through an update', function () {
    $this->patch(route('tasks.update', $this->task), ['column_id' => boardColumn($this->user, 'Done')->id, 'position' => 9]);

    expect($this->task->refresh())->column_id->toBe(boardColumn($this->user, 'Today')->id)->position->toBe(0);
});

it('adds and deletes subtasks', function () {
    $this->post(route('subtasks.store', $this->task), ['name' => ' First step '])->assertSessionHasNoErrors();

    $subTask = $this->task->subTasks()->sole();
    expect($subTask)->name->toBe('First step')->finished->toBeFalse();

    $this->delete(route('subtasks.destroy', $subTask))->assertRedirect();
    expect($this->task->subTasks()->count())->toBe(0);

    $this->post(route('subtasks.store', $this->task), ['name' => ''])->assertSessionHasErrors('name');
});

it('keeps other users out', function () {
    $task = Task::factory()->in(boardColumn(userWithBoard(), 'Today'))->create(['name' => 'Theirs']);
    $subTask = SubTask::factory()->for($task)->create();

    $this->patch(route('tasks.update', $task), ['name' => 'Mine'])->assertForbidden();
    $this->post(route('subtasks.store', $task), ['name' => 'Mine'])->assertForbidden();
    $this->delete(route('subtasks.destroy', $subTask))->assertForbidden();

    expect($task->refresh()->name)->toBe('Theirs')->and($task->subTasks()->count())->toBe(1);
});
