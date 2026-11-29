<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * B23 (ревью 2026-11-28): счётчик `pools.post_count` ведётся только при реальном
 * изменении состава пула — повторное добавление не инкрементит, удаление
 * отсутствующего поста не декрементит, а обычные добавление/удаление пересчитывают
 * счётчик через `CountersService::recomputePools()`.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolCounterOwner(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('adding the same post twice does not increment the counter', function () {
    $owner = poolCounterOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    $post = Post::factory()->create();

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $post->id])
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(1);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $post->id]);

    expect($pool->fresh()->post_count)->toBe(1)
        ->and($pool->posts()->count())->toBe(1);
});

test('removing a post that is not in the pool does not decrement the counter', function () {
    $owner = poolCounterOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    $post = Post::factory()->create();

    // `{post:ulid}` резолвится как дочерний для пула (скоуп-биндинг через
    // `Pool::posts()`), поэтому пост вне пула отдаёт 404 ещё до контроллера —
    // счётчик не уходит в минус.
    $this->actingAs($owner)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $post->ulid]))
        ->assertNotFound();

    expect($pool->fresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0);
});

test('adding and removing a post keeps the counter correct', function () {
    $owner = poolCounterOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    $post = Post::factory()->create();

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $post->id])
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(1)
        ->and($pool->posts()->count())->toBe(1);

    $this->actingAs($owner)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $post->ulid]))
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0);
});

test('removing one of several posts recomputes the counter', function () {
    $owner = poolCounterOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'post_count' => 0]);
    [$first, $second] = Post::factory()->count(2)->create();
    $pool->posts()->attach($first->id, ['sequence' => 1]);
    $pool->posts()->attach($second->id, ['sequence' => 2]);
    $pool->update(['post_count' => 2]);

    $this->actingAs($owner)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $first->ulid]))
        ->assertRedirect();

    expect($pool->fresh()->post_count)->toBe(1)
        ->and($pool->posts()->pluck('posts.id')->all())->toBe([$second->id]);
});
