<?php

use App\Models\Estimate;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Estimated hours for the seven days starting on the given Monday (null = no row).
 */
function estimatedWeek(string $monday): array
{
    return collect(range(0, 6))->map(function (int $offset) use ($monday) {
        $estimate = Estimate::query()->where('date', CarbonImmutable::parse($monday)->addDays($offset)->toDateString())->first();

        return $estimate ? $estimate->seconds / 3600.0 : null;
    })->all();
}

beforeEach(function () {
    config(['estimates.base_seconds' => 6 * 3600]);
    $this->user = User::factory()->create();
});

it('fills only the month with the base hours when no options are given', function () {
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12'])->assertSuccessful();

    expect(Estimate::query()->count())->toBe(31)
        ->and(estimatedWeek('2026-11-30'))->toBe([null, 6.0, 6.0, 6.0, 6.0, 0.0, 0.0])
        ->and(estimatedWeek('2026-12-28'))->toBe([6.0, 6.0, 6.0, 6.0, null, null, null]);
});

it('shares the weekly hours between the open weekdays and puts the remainder on Saturday', function (array $options, array $expected) {
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12'] + $options)->assertSuccessful();

    expect(estimatedWeek('2026-11-30'))->toBe($expected);
})->with([
    '30h with 10h fixed' => [['--weekly' => '30', '--mon' => '6', '--wed' => '4'], [6.0, 6.5, 4.0, 6.5, 6.5, 0.5, 0.0]],
    '31h with 10h fixed' => [['--weekly' => '31', '--mon' => '6', '--wed' => '4'], [6.0, 7.0, 4.0, 7.0, 7.0, 0.0, 0.0]],
    '34h with 10h fixed' => [['--weekly' => '34', '--mon' => '6', '--wed' => '4'], [6.0, 8.0, 4.0, 8.0, 8.0, 0.0, 0.0]],
    '35h with 10h fixed' => [['--weekly' => '35', '--mon' => '6', '--wed' => '4'], [6.0, 8.0, 4.0, 8.0, 8.0, 1.0, 0.0]],
    'no fixed days' => [['--weekly' => '32'], [6.0, 6.0, 6.0, 6.0, 6.0, 2.0, 0.0]],
    'cap below the fixed days' => [['--weekly' => '8', '--mon' => '6', '--wed' => '4'], [6.0, 0.0, 2.0, 0.0, 0.0, 0.0, 0.0]],
    'weekend options' => [['--weekly' => '30', '--sat' => '2', '--sun' => '3'], [5.0, 5.0, 5.0, 5.0, 5.0, 2.0, 3.0]],
]);

it('applies each weekly value to a full Monday-Sunday week', function () {
    $this->artisan('app:initialize-estimation', [
        'YearMonth' => '2026-12', '--weekly' => '30,32,32,18,0', '--mon' => '6', '--wed' => '4',
    ])->assertSuccessful();

    expect(Estimate::query()->count())->toBe(35)
        ->and(estimatedWeek('2026-11-30'))->toBe([6.0, 6.5, 4.0, 6.5, 6.5, 0.5, 0.0])
        ->and(estimatedWeek('2026-12-07'))->toBe([6.0, 7.0, 4.0, 7.0, 7.0, 1.0, 0.0])
        ->and(estimatedWeek('2026-12-14'))->toBe([6.0, 7.0, 4.0, 7.0, 7.0, 1.0, 0.0])
        ->and(estimatedWeek('2026-12-21'))->toBe([6.0, 2.5, 4.0, 2.5, 2.5, 0.5, 0.0])
        ->and(estimatedWeek('2026-12-28'))->toBe([0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0]);
});

it('uses the day options and base hours in weeks without a weekly value', function () {
    $this->artisan('app:initialize-estimation', [
        'YearMonth' => '2026-12', '--weekly' => '30', '--mon' => '4',
    ])->assertSuccessful();

    expect(estimatedWeek('2026-12-07'))->toBe([4.0, 6.0, 6.0, 6.0, 6.0, 0.0, 0.0])
        ->and(estimatedWeek('2026-12-28'))->toBe([4.0, 6.0, 6.0, 6.0, null, null, null]);
});

it('keeps existing days, counts them toward the weekly max and is safe to rerun', function () {
    $this->user->estimates()->create(['date' => '2026-11-30', 'seconds' => 10 * 3600]);

    $arguments = ['YearMonth' => '2026-12', '--weekly' => '30', '--mon' => '6', '--wed' => '4'];
    $this->artisan('app:initialize-estimation', $arguments)->assertSuccessful();
    $this->artisan('app:initialize-estimation', $arguments)->assertSuccessful();

    expect(estimatedWeek('2026-11-30'))->toBe([10.0, 5.0, 4.0, 5.0, 5.0, 1.0, 0.0])
        ->and(Estimate::query()->count())->toBe(32);
});

it('warns when existing days already exceed the weekly max', function () {
    $this->user->estimates()->create(['date' => '2026-11-30', 'seconds' => 10 * 3600]);

    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12', '--weekly' => '8'])
        ->expectsOutputToContain('Total is 10h, but the weekly max is 8h.')
        ->assertSuccessful();

    expect(estimatedWeek('2026-11-30'))->toBe([10.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0]);
});

it('rejects invalid options without saving anything', function (array $options) {
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12'] + $options)->assertFailed();

    expect(Estimate::query()->count())->toBe(0);
})->with([
    'not a 0.5 step' => [['--mon' => '6.25']],
    'negative' => [['--mon' => '-1']],
    'over 24 hours' => [['--mon' => '25']],
    'empty weekly value' => [['--weekly' => '30,,32']],
    'too many weeks' => [['--weekly' => '30,32,32,18,0,10']],
    'weekly value too large' => [['--weekly' => '30,300']],
]);

it('asks for the user only when there are several', function () {
    $other = User::factory()->create(['email' => 'other@example.com']);

    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12'])->assertFailed();
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12', '--user' => 'nobody@example.com'])->assertFailed();
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-12', '--user' => 'other@example.com'])->assertSuccessful();

    expect($other->estimates()->count())->toBe(31)->and($this->user->estimates()->count())->toBe(0);
});

it('plans the current month on the user\'s calendar by default', function () {
    // Still July in Vancouver.
    $this->travelTo('2026-08-01 05:00:00');

    $this->artisan('app:initialize-estimation')->assertSuccessful();

    expect($this->user->estimates()->min('date'))->toBe('2026-07-01');
});

it('rejects a month it cannot read', function () {
    $this->artisan('app:initialize-estimation', ['YearMonth' => '2026-13'])->assertFailed();
});
