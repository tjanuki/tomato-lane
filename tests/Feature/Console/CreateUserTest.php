<?php

use App\Models\User;

it('creates a verified user with a board', function () {
    $this->artisan('app:create-user', ['email' => 'me@example.com'])
        ->expectsQuestion('Password', 'secret-password')
        ->expectsQuestion('Repeat the password', 'secret-password')
        ->assertSuccessful();

    $user = User::query()->sole();
    expect($user->name)->toBe('me')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->columns()->count())->toBe(10);
});

it('explains what is wrong', function () {
    $this->artisan('app:create-user', ['email' => 'me@example.com'])
        ->expectsQuestion('Password', 'secret-password')
        ->expectsQuestion('Repeat the password', 'something-else')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
