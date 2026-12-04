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

// Волна 12: баннер очереди модерации на главной.

test('moderator gets the moderation queue counts', function () {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    Post::factory()->pending()->create();
    Post::factory()->create(['status' => Post::STATUS_FLAGGED]);
    // `deleted` — не очередь модерации: он остаётся в `counters.hidden`.
    Post::factory()->create(['status' => Post::STATUS_DELETED]);
    Post::factory()->create();

    $this->actingAs($moderator)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('queue.pending', 1)
            ->where('queue.flagged', 1)
            ->where('queue.total', 2));
});

test('guest and regular user do not get the moderation queue', function () {
    Post::factory()->pending()->create();

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('queue', null));

    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('queue', null));
});
