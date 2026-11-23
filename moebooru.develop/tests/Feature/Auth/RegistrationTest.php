<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->seed(RoleAndPermissionSeeder::class);
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('a new user gets the user role with its permissions', function () {
    $this->post(route('register.store'), [
        'name' => 'Role Check',
        'email' => 'role-check@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect();

    $user = User::query()->where('email', 'role-check@example.com')->firstOrFail();

    // Н4 пост-ревью: без роли новый аккаунт не мог даже голосовать.
    expect($user->hasRole('user'))->toBeTrue()
        ->and($user->can('posts.vote'))->toBeTrue()
        ->and($user->can('posts.favorite'))->toBeTrue()
        ->and($user->can('posts.flag'))->toBeTrue()
        ->and($user->can('comments.create'))->toBeTrue();
});
