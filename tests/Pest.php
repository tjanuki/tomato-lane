<?php

use App\Board\DefaultBoard;
use App\Models\Column;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Board helpers
|--------------------------------------------------------------------------
*/

/** A verified user with the default ten-column board. */
function userWithBoard(): User
{
    $user = User::factory()->create();
    app(DefaultBoard::class)->createFor($user);

    return $user;
}

/** One of the user's columns, by name. */
function boardColumn(User $user, string $name): Column
{
    return $user->columns()->where('name', $name)->firstOrFail();
}

/** Finished time on a card, from a moment on the Vancouver clock. */
function spend(Task $task, string $startedAt, float $hours): void
{
    $task->user->timeEntries()->create([
        'task_id' => $task->id,
        'started_at' => $start = CarbonImmutable::parse($startedAt, 'America/Vancouver')->utc(),
        'ended_at' => $start->addSeconds((int) ($hours * 3600)),
    ]);
}
