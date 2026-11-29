<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * B1 (волна 4): комментарии отдаются страницами по курсору.
 *
 * Раньше страница поста отдавала все комментарии (1000+ рендерились секундами),
 * а API — `->get()` без meta/links. Теперь 50 корней + их ответы, остальное —
 * «Показать ещё» (`GET /posts/{post}/comments?cursor=…`) и `cursorPaginate` в API.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole('user');

    $this->post = Post::factory()->create();

    Comment::factory()->count(60)->create([
        'post_id' => $this->post->getKey(),
        'user_id' => $this->user->getKey(),
        'parent_id' => null,
    ]);
});

test('post page returns the first comments page with meta', function () {
    $props = $this->get("/posts/{$this->post->ulid}")->viewData('page')['props'];

    expect($props['comments'])->toHaveCount(50)
        ->and($props['commentsMeta']['total'])->toBe(60)
        ->and($props['commentsMeta']['has_more'])->toBeTrue()
        ->and($props['commentsMeta']['next_cursor'])->not->toBeNull();
});

test('show more endpoint returns the remaining comments by cursor', function () {
    $first = $this->getJson("/posts/{$this->post->ulid}/comments")
        ->assertOk()
        ->json();

    expect($first['data'])->toHaveCount(50)
        ->and($first['meta']['has_more'])->toBeTrue();

    $second = $this->getJson('/posts/'.$this->post->ulid.'/comments?cursor='.urlencode((string) $first['meta']['next_cursor']))
        ->assertOk()
        ->json();

    expect($second['data'])->toHaveCount(10)
        ->and($second['meta']['has_more'])->toBeFalse()
        ->and($second['meta']['next_cursor'])->toBeNull();
});

test('replies stay with their root on the page boundary', function () {
    $post = Post::factory()->create();

    // 49 корней влезают в страницу, 50-й — тоже; ответ на последний корень
    // должен попасть в ту же страницу, иначе останется без родителя.
    $root = Comment::factory()->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'parent_id' => null,
    ]);

    Comment::factory()->count(48)->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'parent_id' => null,
    ]);

    $last = Comment::factory()->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'parent_id' => null,
    ]);

    $reply = Comment::factory()->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'parent_id' => $last->getKey(),
    ]);

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];
    $ulids = collect($props['comments'])->pluck('ulid');

    expect($ulids)->toContain($root->ulid)
        ->and($ulids)->toContain($last->ulid)
        ->and($ulids)->toContain($reply->ulid)
        ->and($props['commentsMeta']['total'])->toBe(51);
});

test('comments endpoint hides spam from guests', function () {
    $post = Post::factory()->create();

    Comment::factory()->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'body' => 'обычный',
        'is_spam' => false,
    ]);
    Comment::factory()->spam()->create([
        'post_id' => $post->getKey(),
        'user_id' => $this->user->getKey(),
        'body' => 'спам',
    ]);

    $payload = $this->getJson("/posts/{$post->ulid}/comments")->assertOk()->json();

    expect(collect($payload['data'])->pluck('body'))->toContain('обычный')
        ->and(collect($payload['data'])->pluck('body'))->not->toContain('спам');
});

test('api comments use cursor pagination with meta and links', function () {
    $first = $this->getJson("/api/v1/posts/{$this->post->ulid}/comments")
        ->assertOk()
        ->json();

    expect($first['data'])->toHaveCount(50)
        ->and($first['meta']['has_more'])->toBeTrue()
        ->and($first['meta']['next_cursor'])->not->toBeNull()
        ->and($first['links']['next'])->toContain('cursor=');
});

test('comments endpoint follows post visibility', function () {
    $private = Post::factory()->private()->create(['rating' => Post::RATING_SAFE]);

    $this->getJson("/posts/{$private->ulid}/comments")->assertNotFound();

    $this->actingAs($this->user)
        ->getJson("/posts/{$private->ulid}/comments")
        ->assertNotFound();
});
