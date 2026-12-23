<?php

use App\Models\Task;

beforeEach(function () {
    $this->user = userWithBoard();
    $this->actingAs($this->user);
    $this->names = fn () => $this->user->columns()->pluck('name')->all();
});

it('adds a column at the right end', function () {
    $this->post(route('columns.store'), ['name' => ' Waiting '])->assertSessionHasNoErrors();

    expect(($this->names)())->toHaveCount(11)->and(last(($this->names)()))->toBe('Waiting');
});

it('renames a column and sets or clears its limit', function () {
    $today = boardColumn($this->user, 'Today');

    $this->put(route('columns.update', $today), ['name' => 'Now', 'wip_limit' => 3])->assertSessionHasNoErrors();
    expect($today->refresh())->name->toBe('Now')->wip_limit->toBe(3);

    $this->put(route('columns.update', $today), ['name' => 'Now', 'wip_limit' => null]);
    expect($today->refresh()->wip_limit)->toBeNull();

    $this->put(route('columns.update', $today), ['name' => '', 'wip_limit' => 0])->assertSessionHasErrors(['name', 'wip_limit']);
});

it('reorders the columns', function () {
    $ids = $this->user->columns()->pluck('id')->reverse()->values()->all();

    $this->put(route('columns.reorder'), ['ordered_ids' => $ids])->assertSessionHasNoErrors();

    expect($this->user->columns()->pluck('id')->all())->toBe($ids);
});

it('refuses an order that is not exactly the user\'s columns', function () {
    $ids = $this->user->columns()->pluck('id')->all();
    $foreign = boardColumn(userWithBoard(), 'Today')->id;

    $this->put(route('columns.reorder'), ['ordered_ids' => array_slice($ids, 1)])->assertSessionHasErrors('ordered_ids');
    $this->put(route('columns.reorder'), ['ordered_ids' => [$foreign, ...array_slice($ids, 1)]])->assertSessionHasErrors('ordered_ids');

    expect($this->user->columns()->pluck('id')->all())->toBe($ids);
});

it('deletes only empty columns, and never Done', function () {
    Task::factory()->in(boardColumn($this->user, 'Today'))->create();

    $this->delete(route('columns.destroy', boardColumn($this->user, 'Today')))->assertSessionHasErrors('column');
    $this->delete(route('columns.destroy', boardColumn($this->user, 'Done')))->assertSessionHasErrors('column');
    $this->delete(route('columns.destroy', boardColumn($this->user, 'Ideas')))->assertSessionHasNoErrors();

    expect(($this->names)())->toContain('Today', 'Done')->not->toContain('Ideas');
});

it('keeps other users out', function () {
    $column = boardColumn(userWithBoard(), 'Ideas');

    $this->put(route('columns.update', $column), ['name' => 'Mine'])->assertForbidden();
    $this->delete(route('columns.destroy', $column))->assertForbidden();

    expect($column->refresh()->name)->toBe('Ideas');
});
