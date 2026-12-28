<?php

use App\Models\User;

/** The planned hours of a week in the preview. */
function previewWeek(array $input, int $week = 0): array
{
    return array_map(
        fn (array $day) => $day['planned'] === null ? null : $day['planned'] / 3600,
        test()->getJson(route('estimates.plan.show', $input))->assertOk()->json($week),
    );
}

beforeEach(function () {
    config(['estimates.base_seconds' => 6 * 3600]);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->input = ['month' => '2026-12', 'days' => ['mon' => 6, 'wed' => 4], 'weekly' => [30, 32, 32, 18, 0]];
});

it('is only for users', function () {
    auth()->logout();

    $this->get(route('estimates.plan.show', $this->input))->assertRedirect(route('login'));
    $this->post(route('estimates.plan.store'), $this->input)->assertRedirect(route('login'));
});

it('previews the month without saving it', function () {
    expect(previewWeek($this->input))->toEqual([6, 6.5, 4, 6.5, 6.5, 0.5, 0])
        ->and(previewWeek($this->input, 3))->toEqual([6, 2.5, 4, 2.5, 2.5, 0.5, 0])
        ->and($this->user->estimates()->count())->toBe(0);
});

it('saves what the preview shows, for this user only', function () {
    $other = User::factory()->create();
    $other->estimates()->create(['date' => '2026-12-01', 'seconds' => 3600]);
    $preview = $this->getJson(route('estimates.plan.show', $this->input))->json();

    $this->post(route('estimates.plan.store'), $this->input)->assertRedirect()->assertSessionHasNoErrors();

    $saved = $this->user->estimates()->toBase()->orderBy('date')->pluck('seconds', 'date')->all();
    expect($saved)->toBe(array_column(array_merge(...$preview), 'planned', 'date'))->toHaveCount(35)
        ->and($other->estimates()->sole()->seconds)->toBe(3600);
});

it('plans the same month as the command', function () {
    $this->post(route('estimates.plan.store'), $this->input);
    $other = User::factory()->create(['email' => 'other@example.com']);
    $this->artisan('app:initialize-estimation', [
        'YearMonth' => '2026-12', '--user' => 'other@example.com', '--weekly' => '30,32,32,18,0', '--mon' => '6', '--wed' => '4',
    ])->assertSuccessful();

    $plan = fn (User $user) => $user->estimates()->toBase()->orderBy('date')->pluck('seconds', 'date')->all();
    expect($plan($this->user))->toBe($plan($other));
});

it('lets a week in the middle go without a max', function () {
    $input = ['month' => '2026-12', 'weekly' => [1 => 20, 3 => null]];

    expect(previewWeek($input))->toEqual([null, 6, 6, 6, 6, 0, 0])
        ->and(previewWeek($input, 1))->toEqual([4, 4, 4, 4, 4, 0, 0])
        ->and(previewWeek($input, 3))->toEqual([6, 6, 6, 6, 6, 0, 0]);
});

it('keeps planned days, also those of 0 hours, unless they may be replaced', function () {
    $this->user->estimates()->create(['date' => '2026-12-28', 'seconds' => 0]);
    $this->user->estimates()->create(['date' => '2027-01-01', 'seconds' => 3600]);
    $input = ['month' => '2026-12', 'days' => ['mon' => 5]];

    expect(previewWeek($input, 4))->toEqual([0, 6, 6, 6, 1, null, null])
        // Without a max, the days of the next month are not part of the plan.
        ->and(previewWeek($input + ['replace' => 1], 4))->toEqual([5, 6, 6, 6, 1, null, null])
        ->and(previewWeek($input + ['replace' => 1, 'weekly' => [4 => 25]], 4))->toEqual([5, 5, 5, 5, 5, 0, 0]);

    $this->post(route('estimates.plan.store'), $input + ['replace' => true])->assertSessionHasNoErrors();
    expect($this->user->estimates()->where('date', '2026-12-28')->sole()->seconds)->toBe(5 * 3600)
        ->and($this->user->estimates()->where('date', '2027-01-01')->sole()->seconds)->toBe(3600);
});

it('accepts a month that has nothing left to plan', function () {
    $this->post(route('estimates.plan.store'), $this->input);
    $this->post(route('estimates.plan.store'), $this->input)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->user->estimates()->count())->toBe(35);
});

it('rejects invalid input without saving anything', function (array $input, string $field) {
    $input += ['month' => '2026-12'];

    $this->getJson(route('estimates.plan.show', $input))->assertJsonValidationErrors($field);
    $this->post(route('estimates.plan.store'), $input)->assertSessionHasErrors($field);
    expect($this->user->estimates()->count())->toBe(0);
})->with([
    'month' => [['month' => '2026-13'], 'month'],
    'not a 0.5 step' => [['days' => ['mon' => 6.25]], 'days.mon'],
    'over 24 hours' => [['days' => ['mon' => 25]], 'days.mon'],
    'unknown day' => [['days' => ['day' => 6]], 'days'],
    'negative max' => [['weekly' => [-1]], 'weekly.0'],
    'too many weeks' => [['weekly' => [5 => 30]], 'weekly'],
    'more than 24 hours on a day' => [['weekly' => [168]], 'weekly'],
]);
