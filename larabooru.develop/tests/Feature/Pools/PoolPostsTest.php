<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Состав пула (волна 10): добавление поста по id и по ULID, дубликат,
 * удаление из пула и пересчёт `post_count`, права.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolOwner(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('post can be added to a pool by ulid', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();

    $this->actingAs($owner)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $post->ulid])
        ->assertSessionHasNoErrors();

    expect($pool->posts()->whereKey($post->id)->exists())->toBeTrue();
    expect($pool->refresh()->post_count)->toBe(1);
});

test('post can be added to a pool by numeric id', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();

    $this->actingAs($owner)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $post->id])
        ->assertSessionHasNoErrors();

    expect($pool->posts()->whereKey($post->id)->exists())->toBeTrue();
    expect($pool->refresh()->post_count)->toBe(1);
});

test('adding the same post twice is rejected', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->actingAs($owner)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $post->ulid])
        ->assertSessionHasErrors('post_id');

    expect($pool->posts()->count())->toBe(1);
});

test('post can be removed from a pool and count is recalculated', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->actingAs($owner)
        ->delete('/pools/'.$pool->ulid.'/posts/'.$post->ulid)
        ->assertSessionHasNoErrors();

    expect($pool->posts()->whereKey($post->id)->exists())->toBeFalse();
    expect($pool->refresh()->post_count)->toBe(0);
    // Пост остаётся на сайте — удаляется только связь.
    expect(Post::query()->whereKey($post->id)->exists())->toBeTrue();
});

test('soft-deleted post cannot be added to a pool', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();
    $post->delete();

    $this->actingAs($owner)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $post->id])
        ->assertSessionHasErrors('post_id');

    expect($pool->posts()->count())->toBe(0);
});

test('private post of a stranger is reported as not found, not as forbidden', function () {
    $owner = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $hidden = Post::factory()->private()->create();

    // 403 раскрывал бы существование чужого private-поста (ADR-0020): ответ
    // должен совпадать с «пост не найден».
    $this->actingAs($owner)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $hidden->ulid])
        ->assertSessionHasErrors(['post_id' => __('common.post_not_found')]);

    expect($pool->posts()->count())->toBe(0);
});

test('stranger cannot change the pool', function () {
    $owner = poolOwner();
    $stranger = poolOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();

    $this->actingAs($stranger)
        ->post('/pools/'.$pool->ulid.'/posts', ['post_id' => $post->ulid])
        ->assertForbidden();

    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->actingAs($stranger)
        ->delete('/pools/'.$pool->ulid.'/posts/'.$post->ulid)
        ->assertForbidden();

    expect($pool->posts()->whereKey($post->id)->exists())->toBeTrue();
});
