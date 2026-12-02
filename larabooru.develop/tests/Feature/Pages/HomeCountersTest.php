<?php

use App\Models\AppSetting;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Счётчик «Скрытые» на главной: объём скрытого контента — служебная информация,
 * поэтому число отдаётся только стаффу (ревью 2026-11-28, B12).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    AppSetting::set('home_mode', 'counter');
});

test('guest counter counts only active safe posts', function () {
    Post::factory()->create(['rating' => 'safe']);
    Post::factory()->create(['rating' => 'explicit']);
    Post::factory()->pending()->create();

    // Счётчик главной — «изображений в постах»: гость видит только active+safe
    // (guestSafe), поэтому и число совпадает с тем, что он может открыть.
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home')
            ->where('counters.posts', 1));
});

test('guest does not get the hidden counter', function () {
    Post::factory()->pending()->create();
    Post::factory()->create();

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home')
            ->where('counters.hidden', null));
});

test('regular user does not get the hidden counter', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    Post::factory()->pending()->create();
    Post::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('counters.hidden', null));
});

test('moderator gets the hidden counter', function () {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    Post::factory()->pending()->create();
    Post::factory()->create(['status' => Post::STATUS_FLAGGED]);
    Post::factory()->create();

    $this->actingAs($moderator)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('counters.hidden', 2));
});
