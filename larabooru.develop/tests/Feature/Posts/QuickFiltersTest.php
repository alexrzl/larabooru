<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Быстрые фильтры главной: свежее / лучшее за неделю / за месяц (2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function quickPost(int $score, int $daysAgo): Post
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return Post::factory()->create([
        'user_id' => $user->id,
        'score' => $score,
        'created_at' => now()->subDays($daysAgo),
    ]);
}

test('week filter returns only fresh posts ordered by score', function () {
    $fresh = quickPost(5, 2);
    quickPost(99, 20);

    $this->get('/posts?sort=score&period=week')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', 'week')
            ->has('posts.data', 1)
            ->where('posts.data.0.ulid', $fresh->ulid));
});

test('month filter includes posts up to 30 days old', function () {
    quickPost(3, 10);
    quickPost(4, 25);
    quickPost(50, 40);

    $this->get('/posts?sort=score&period=month')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', 'month')
            ->has('posts.data', 2));
});

test('fresh filter has no period restriction', function () {
    quickPost(1, 1);
    quickPost(2, 40);

    $this->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', null)
            ->has('posts.data', 2));
});
