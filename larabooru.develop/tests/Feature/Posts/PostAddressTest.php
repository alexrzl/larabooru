<?php

use App\Models\Post;
use App\Models\User;
use App\Support\Posts\PostUrl;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Гибридный адрес поста (решение D-1, ревью 2026-11-28).
 *
 * Публичный активный пост адресуется числовым id, остальные — только ULID:
 * числовой id непубличного поста маршрут не резолвит (404), чтобы перебором
 * `/posts/1..N` нельзя было увидеть скрытое.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole('user');
});

test('public active post resolves by numeric id', function () {
    $post = Post::factory()->create(['visibility' => Post::VISIBILITY_PUBLIC, 'status' => Post::STATUS_ACTIVE]);

    $this->get("/posts/{$post->id}")->assertOk();
    $this->actingAs($this->user)->get("/posts/{$post->id}")->assertOk();
});

test('numeric id does not resolve a non-public post', function (string $state) {
    $post = Post::factory()->{$state}()->create();

    // Даже автору: канонический адрес непубличного поста — ULID, числовой id
    // не должен существовать (иначе виден перебор).
    $this->actingAs($this->user)
        ->get("/posts/{$post->id}")
        ->assertNotFound();
})->with(['unlisted', 'private', 'pending', 'flagged']);

test('ulid resolves any post the policy allows', function () {
    $private = Post::factory()->private()->create(['user_id' => $this->user->getKey(), 'rating' => Post::RATING_SAFE]);

    $this->actingAs($this->user)->get("/posts/{$private->ulid}")->assertOk();

    // Другой пользователь — не автор — не видит приватный пост даже по ULID.
    $stranger = User::factory()->create(['email_verified_at' => now()]);
    $stranger->assignRole('user');

    $this->actingAs($stranger)->get("/posts/{$private->ulid}")->assertForbidden();
});

test('post url helper follows the hybrid rule', function () {
    $public = Post::factory()->create();
    $unlisted = Post::factory()->unlisted()->create();
    $pending = Post::factory()->pending()->create();

    expect(PostUrl::path($public))->toBe('/posts/'.$public->getKey())
        ->and(PostUrl::path($unlisted))->toBe('/posts/'.$unlisted->ulid)
        ->and(PostUrl::path($pending))->toBe('/posts/'.$pending->ulid)
        ->and(PostUrl::isCanonicalById($public))->toBeTrue()
        ->and(PostUrl::isCanonicalById($unlisted))->toBeFalse();
});

test('edit redirect keeps the hybrid address', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('admin');

    $public = Post::factory()->create();
    $unlisted = Post::factory()->unlisted()->create();

    $this->actingAs($admin)
        ->get("/posts/{$public->ulid}/edit")
        ->assertRedirect('/posts/'.$public->getKey().'?modal=edit');

    $this->actingAs($admin)
        ->get("/posts/{$unlisted->ulid}/edit")
        ->assertRedirect('/posts/'.$unlisted->ulid.'?modal=edit');
});

test('comment moderation rows expose a ready post url', function () {
    $moderator = User::factory()->create(['email_verified_at' => now()]);
    $moderator->assignRole('moderator');

    $post = Post::factory()->create();
    $comment = $post->comments()->create([
        'user_id' => $moderator->getKey(),
        'body' => 'test comment',
        'is_spam' => false,
    ]);

    expect($comment->exists)->toBeTrue();

    $props = $this->actingAs($moderator)
        ->get('/comments')
        ->viewData('page')['props'];

    $row = collect($props['comments']['data'])->firstWhere('ulid', $comment->ulid);

    expect($row)->not->toBeNull()
        ->and($row['post_url'])->toBe('/posts/'.$post->getKey());
});
