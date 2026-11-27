<?php

use App\Models\AppSetting;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Главная страница: режим `home_mode` переключается в админке (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function homeAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

test('home renders latest posts by default', function () {
    Post::factory()->count(2)->create();

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('posts/Index')->has('posts.data'));
});

test('home renders booru counter when admin switches the mode', function () {
    Post::factory()->create();

    $this->actingAs(homeAdmin())
        ->patch('/admin/settings/platform', ['home_mode' => 'counter'])
        ->assertRedirect();

    expect(AppSetting::get('home_mode'))->toBe('counter');

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home')
            ->where('counters.posts', 1)
            ->has('counters.hidden')
            ->has('counters.tags'));
});

test('regular user cannot change platform settings', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->patch('/admin/settings/platform', ['home_mode' => 'counter'])
        ->assertForbidden();

    expect(AppSetting::get('home_mode'))->toBeNull();
});
