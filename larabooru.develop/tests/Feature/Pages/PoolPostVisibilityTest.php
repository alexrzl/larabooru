<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Состав пула не должен раскрывать скрытый пост: добавление чужого
 * `private`/`pending` поста запрещено политикой видимости
 * (найдено сверх ревью 2026-11-28, §3.4 плана).
 *
 * С волны 10 ответ — **422 с тем же текстом, что «пост не найден»**, а не 403:
 * разница 403/422 раскрывала бы существование чужого private-поста (ADR-0020).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('a private post cannot be added to a pool', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');
    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    $private = Post::factory()->private()->create(['user_id' => $stranger->id]);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $private->id])
        ->assertSessionHasErrors(['post_id' => __('common.post_not_found')]);

    expect($pool->fresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0);
});

test('a pending post of another user cannot be added to a pool', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');
    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    $pending = Post::factory()->pending()->create(['user_id' => $stranger->id]);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $pending->id])
        ->assertSessionHasErrors(['post_id' => __('common.post_not_found')]);

    expect($pool->fresh()->post_count)->toBe(0);
});

test('an already pooled hidden post is reported as not found', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');
    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $private = Post::factory()->private()->create(['user_id' => $stranger->id]);
    $pool->posts()->attach($private->id, ['sequence' => 1]);

    // Дубликат чужого скрытого поста не должен отвечать «уже в пуле»:
    // это раскрывало бы факт членства (ADR-0020).
    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $private->id])
        ->assertSessionHasErrors(['post_id' => __('common.post_not_found')]);

    expect($pool->posts()->count())->toBe(1);
});

test('a public post is added and the counter grows', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');
    $post = Post::factory()->create();

    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $post->id])
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(1)
        ->and($pool->posts()->pluck('posts.id')->all())->toBe([$post->id]);
});

test('staff can add a pending post of another user to a pool', function () {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');
    $stranger = User::factory()->create();
    $stranger->assignRole('user');
    $pending = Post::factory()->pending()->create(['user_id' => $stranger->id]);

    $pool = Pool::factory()->create(['user_id' => $moderator->id, 'post_count' => 0]);

    $this->actingAs($moderator)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $pending->id])
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(1);
});
