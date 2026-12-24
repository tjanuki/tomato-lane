<?php

use App\Enums\TimerKind;
use App\Models\Task;
use App\Models\TimerSession;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    // Wednesday 14:00 in Vancouver.
    $this->travelTo('2026-07-22 21:00:00');
});

it('gives the test account a history that the app itself could have made', function () {
    app(DemoSeeder::class)->run(months: 2);

    $user = User::query()->where('email', DemoSeeder::EMAIL)->sole();
    $entries = DB::table('time_entries')->where('user_id', $user->id)->orderBy('started_at')->get();

    expect($entries->count())->toBeGreaterThan(300)
        ->and($entries->max('ended_at'))->toBeLessThanOrEqual('2026-07-22 21:00:00+00')
        ->and($entries->contains(fn ($entry) => str_starts_with($entry->started_at, '2026-07-22')))->toBeTrue()
        ->and($entries->sliding(2)->filter(fn ($pair) => $pair->first()->ended_at > $pair->last()->started_at)->count())->toBe(0);

    // Every kind of time is there, and the entries fill their session exactly.
    expect($entries->whereNull('timer_session_id'))->not->toBeEmpty()
        ->and($user->timerSessions()->distinct()->pluck('kind')->map(fn (TimerKind $kind) => $kind->value)->sort()->values()->all())->toBe(['break', 'pomodoro', 'stopwatch'])
        ->and($user->timerSessions()->completedPomodoros()->count())->toBeGreaterThan(100);
    $user->timerSessions()->where('kind', '!=', TimerKind::Break)->with('entries')->get()->each(function (TimerSession $session) {
        expect($session->entries->min('started_at')->equalTo($session->started_at))->toBeTrue()
            ->and($session->entries->max('ended_at')->equalTo($session->ended_at))->toBeTrue();
    });

    // Only finished cards are in Done.
    expect($user->tasks()->whereRelation('column', 'kind', 'done')->whereNull('completed_at')->count())->toBe(0)
        ->and($user->tasks()->whereRelation('column', 'kind', '!=', 'done')->whereNotNull('completed_at')->count())->toBe(0)
        ->and(boardColumn($user, 'Today')->tasks()->count())->toBeLessThanOrEqual(10)
        ->and($user->tasks()->where('created_at', '>', now())->count())->toBe(0)
        ->and($user->estimates()->max('date'))->toBe('2026-07-31');

    $this->actingAs($user);
    foreach (['board', 'dashboard', 'estimates.index', 'tasks.index'] as $page) {
        $this->get(route($page))->assertOk();
    }
});

it('starts the test account over and leaves others alone', function () {
    $other = userWithBoard();
    spend(Task::factory()->in(boardColumn($other, 'Today'))->create(), '2026-07-20 09:00', 1);

    app(DemoSeeder::class)->run(months: 1);
    $user = User::query()->where('email', DemoSeeder::EMAIL)->sole();
    $count = fn () => [$user->tasks()->count(), $user->timeEntries()->count(), $user->timerSessions()->count(), $user->estimates()->count(), $user->columns()->count(), $user->projects()->count()];
    $before = $count();

    app()->forgetInstance(DemoSeeder::class);
    app(DemoSeeder::class)->run(months: 1);

    expect($count())->toBe($before)
        ->and($other->tasks()->count())->toBe(1)
        ->and($other->timeEntries()->count())->toBe(1);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
});
