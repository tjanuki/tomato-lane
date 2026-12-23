<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the landing page to guests and users', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('canRegister', true)
        ->where('auth.user', null));

    $this->actingAs(User::factory()->create())->get(route('home'))->assertOk();
});
