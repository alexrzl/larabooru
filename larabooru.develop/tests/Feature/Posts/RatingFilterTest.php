<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Фильтр по рейтингу в списке постов (2026-11-27): ранее параметр приходил,
 * но запрос его не учитывал.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function ratingPost(string $rating): Post
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return Post::factory()->create(['user_id' => $user->id, 'rating' => $rating]);
}

test('rating filter narrows the list', function () {
    $this->actingAs(User::factory()->create());

    ratingPost('safe');
    ratingPost('explicit');

    $this->get('/posts?rating=safe')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', 'safe')
            ->has('posts.data', 1)
            ->where('posts.data.0.rating', 'safe'));
});

test('unknown rating is ignored', function () {
    $this->actingAs(User::factory()->create());

    ratingPost('safe');
    ratingPost('explicit');

    $this->get('/posts?rating=hacker')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', null)
            ->has('posts.data', 2));
});
