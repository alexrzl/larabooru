<?php

use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * Гость видит только `safe`-посты (согласовано 2026-11-28): списки, прямая
 * ссылка, соседи, страницы тегов и API. Авторизованный видит всё.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->user = User::factory()->create();
    $this->user->assignRole('user');
});

function guestSafePost(string $rating, ?User $user = null, string $visibility = Post::VISIBILITY_PUBLIC): Post
{
    return Post::factory()->create([
        'user_id' => ($user ?? User::factory()->create())->id,
        'rating' => $rating,
        'visibility' => $visibility,
        'status' => Post::STATUS_ACTIVE,
    ]);
}

test('guest list hides non-safe posts while a user sees them', function () {
    guestSafePost('safe');
    guestSafePost('questionable');
    guestSafePost('explicit');

    $this->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('posts.data', 1)
            ->where('posts.data.0.rating', 'safe'));

    $this->actingAs($this->user)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('posts.data', 3));
});

test('guest gets 403 on a non-safe active public post and can log in', function () {
    $post = guestSafePost('explicit');

    $this->get("/posts/{$post->id}")
        ->assertForbidden()
        ->assertSee('Не для', false)
        ->assertSee('/login', false);

    $this->actingAs($this->user)
        ->get("/posts/{$post->id}")
        ->assertOk();
});

test('guest gets 403 for a private or pending post', function () {
    $private = guestSafePost('safe', null, Post::VISIBILITY_PRIVATE);
    $pending = Post::factory()->create([
        'rating' => Post::RATING_EXPLICIT,
        'visibility' => Post::VISIBILITY_PUBLIC,
        'status' => Post::STATUS_PENDING,
    ]);

    $this->get("/posts/{$private->ulid}")->assertForbidden();
    $this->get("/posts/{$pending->ulid}")->assertForbidden();
});

test('guest neighbors skip non-safe posts', function () {
    $first = guestSafePost('safe');
    $middle = guestSafePost('safe');
    $last = guestSafePost('safe');
    $explicit = guestSafePost('explicit');

    $props = $this->get("/posts/{$middle->id}")->viewData('page')['props'];
    $neighbors = array_filter([
        $props['neighbors']['prev']['ulid'] ?? null,
        $props['neighbors']['next']['ulid'] ?? null,
    ]);

    expect($neighbors)->not->toContain($explicit->ulid);
    expect($neighbors)->toHaveCount(2);
});

test('guest tag page hides non-safe posts', function () {
    $tag = Tag::query()->create(['name' => 'guest_tag', 'slug' => 'guest-tag', 'category' => Tag::CATEGORY_GENERAL]);

    foreach (['safe', 'explicit'] as $rating) {
        $post = guestSafePost($rating);
        $post->tags()->attach($tag->getKey());
        $post->update(['tags_array' => ['guest_tag'], 'tags_string' => 'guest_tag']);
    }

    $this->get("/tags/{$tag->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('posts', 1)
            ->where('posts.0.rating', 'safe'));
});

test('api hides non-safe posts from guests', function () {
    $safe = guestSafePost('safe');
    $explicit = guestSafePost('explicit');

    $this->getJson('/api/v1/posts')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.ulid', $safe->ulid);

    // Решение владельца 2026-12-13 (шаг 5 ревью): скрытый пост в API — 403, как в вебе.
    $this->getJson("/api/v1/posts/{$explicit->ulid}")->assertForbidden();

    Sanctum::actingAs($this->user, ['*']);

    $this->getJson("/api/v1/posts/{$explicit->ulid}")->assertOk();
});
