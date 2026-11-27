<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Быстрый фильтр запоминается в cookie `posts_quick` (2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function cookiePost(int $daysAgo): Post
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return Post::factory()->create([
        'user_id' => $user->id,
        'created_at' => now()->subDays($daysAgo),
    ]);
}

test('cookie week is applied when no query params are given', function () {
    cookiePost(2);
    cookiePost(20);

    $this->withCookie('posts_quick', 'week')
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', 'week')
            ->where('filters.sort', 'score')
            ->has('posts.data', 1));
});

test('explicit query overrides the cookie', function () {
    cookiePost(2);
    cookiePost(20);

    $this->withCookie('posts_quick', 'week')
        ->get('/posts?sort=newest')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', null)
            ->where('filters.sort', 'newest')
            ->has('posts.data', 2));
});

test('fresh cookie means newest without period', function () {
    cookiePost(1);
    cookiePost(40);

    $this->withCookie('posts_quick', 'fresh')
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', null)
            ->where('filters.sort', 'newest'));
});
