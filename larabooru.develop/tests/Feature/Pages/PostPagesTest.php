<?php

use App\Models\Comment;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.3 — страницы постов (props по docs/props-contract.md 10.3).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('posts index renders grid with contract props', function () {
    Post::factory()->count(2)->withTags(['1girl', 'cat_ears'])->create();

    $this->get('/posts?tags=1girl&sort=score')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Index')
            ->has('posts.data', 2)
            ->hasAll(['posts.data', 'posts.meta', 'posts.links', 'filters', 'relatedTags', 'can'])
            ->where('posts.meta.total', 2)
            ->where('filters.tags', '1girl')
            ->where('filters.sort', 'score')
            ->where('can.create_post', false)
            ->has('posts.meta', fn (Assert $meta) => $meta
                ->hasAll(['current_page', 'last_page', 'per_page', 'total'])));
});

test('posts index hides private and pending posts', function () {
    Post::factory()->withTags(['1girl'])->create();
    Post::factory()->withTags(['1girl'])->private()->create();
    Post::factory()->withTags(['1girl'])->pending()->create();

    $this->get('/posts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts.data', 1)
            ->where('posts.meta.total', 1));
});

test('post page renders detail props for a public post', function () {
    $post = Post::factory()->withTags(['1girl', 'cat_ears'])->create();
    Comment::factory()->create(['post_id' => $post->id]);
    Note::factory()->create(['post_id' => $post->id]);

    $this->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Show')
            ->hasAll(['post', 'comments', 'commentsMeta', 'notes', 'relatedPosts', 'tagHistory', 'can'])
            ->where('post.ulid', $post->ulid)
            ->where('post.visibility', Post::VISIBILITY_PUBLIC)
            ->where('post.downloads_count', 0)
            ->has('comments', 1)
            ->has('comments.0.author')
            ->has('notes', 1)
            ->has('post.tags', 2)
            ->where('can.edit', false)
            ->where('can.comment', false));
});

test('post page denies access to private posts', function () {
    $owner = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    // ADR-0020: посторонним отдаём 404, а не 403 — 403 раскрывал бы существование поста.
    $this->get("/posts/{$post->ulid}")->assertForbidden();

    $this->actingAs($owner)
        ->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.ulid', $post->ulid)
            ->where('can.edit', true));
});

test('post page hides pending and flagged posts from guests', function () {
    $owner = tap(User::factory()->create())->assignRole('user');
    $pending = Post::factory()->pending()->create(['user_id' => $owner->id]);
    $flagged = Post::factory()->create(['user_id' => $owner->id, 'status' => Post::STATUS_FLAGGED]);

    // С9 пост-ревью: прямая ссылка больше не обходит пре-модерацию и автофлаг.
    // С 2026-11-29 — 404 вместо 403 (ADR-0020).
    $this->get("/posts/{$pending->ulid}")->assertForbidden();
    $this->get("/posts/{$flagged->ulid}")->assertForbidden();

    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $this->actingAs($moderator)->get("/posts/{$flagged->ulid}")->assertOk();
});

test('post edit page is available to the owner only', function () {
    $owner = tap(User::factory()->create())->assignRole('user');
    $stranger = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->withTags(['1girl'])->create(['user_id' => $owner->id]);

    // Редактирование поста — модалка на странице поста (2026-11-26).
    $this->actingAs($owner)
        ->get("/posts/{$post->ulid}/edit")
        ->assertRedirect("/posts/{$post->id}?modal=edit");

    $this->actingAs($owner)
        ->get("/posts/{$post->ulid}?modal=edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Show')
            ->hasAll(['post', 'can'])
            ->where('post.ulid', $post->ulid)
            ->where('can.edit', true));

    $this->actingAs($stranger)->get("/posts/{$post->ulid}/edit")->assertForbidden();
});

test('favorites page lists favorited posts of the user', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $favorited = Post::factory()->create();
    Post::factory()->create();

    Favorite::factory()->create(['post_id' => $favorited->id, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/favorites')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Favorites')
            ->has('posts.data', 1)
            ->where('posts.meta.total', 1)
            ->where('posts.data.0.ulid', $favorited->ulid));
});

test('posts create page keeps its contract props', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    // Форма загрузки — модалка на списке постов (2026-11-26).
    $this->actingAs($user)
        ->get('/posts/create')
        ->assertRedirect('/posts?modal=create');

    $this->actingAs($user)
        ->get('/posts?modal=create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Index')
            ->hasAll(['limits', 'extensions'])
            ->where('limits.image', '50M')
            ->where('limits.video', '500M'));
});
