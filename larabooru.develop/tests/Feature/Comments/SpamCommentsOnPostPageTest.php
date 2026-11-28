<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Спам-комментарии не показываются в вебе не-стаффу (CommentPolicy::view),
 * а страница поста отдаёт комментарии массивом — фильтр живёт в запросе
 * (найдено сверх ревью 2026-11-28, §3.3 плана).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('guests do not receive spam comments on the post page', function () {
    $post = Post::factory()->create();
    $author = User::factory()->create();

    Comment::factory()->for($post)->for($author)->create(['body' => 'обычный']);
    Comment::factory()->for($post)->for($author)->spam()->create(['body' => 'спам']);

    $this->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('comments', 1)
            ->where('comments.0.body', 'обычный'));
});

test('moderators receive spam comments on the post page', function () {
    $post = Post::factory()->create();
    $author = User::factory()->create();
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    Comment::factory()->for($post)->for($author)->create(['body' => 'обычный']);
    Comment::factory()->for($post)->for($author)->spam()->create(['body' => 'спам']);

    $this->actingAs($moderator)
        ->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('comments', 2));
});
