<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — Pools API: состав пула.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolEditor(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['posts.write'])->plainTextToken];
}

function poolStaffEditor(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', ['posts.write'])->plainTextToken];
}

test('the owner adds a post by id and gets sequence', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id, 'post_count' => 0]);
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $post->id])
        ->assertCreated()
        ->assertJsonPath('data.post_id', $post->id)
        ->assertJsonPath('data.added', true);

    expect($pool->refresh()->post_count)->toBe(1)
        ->and((int) $pool->posts()->whereKey($post->id)->first()?->pivot?->sequence)->toBe(1);
});

test('a post can be added by ulid and repeated calls are idempotent', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id, 'post_count' => 0]);
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $post->ulid])
        ->assertCreated();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $post->ulid])
        ->assertOk()
        ->assertJsonPath('data.added', false);

    expect($pool->refresh()->post_count)->toBe(1);
});

test('removing a post recomputes the counter instead of decrementing blindly', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id, 'post_count' => 1]);
    $post = Post::factory()->create();
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->withToken($token)
        ->deleteJson("/api/v1/pools/{$pool->ulid}/posts/{$post->ulid}")
        ->assertNoContent();

    expect($pool->refresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0);
});

test('api removes the post together with its children in the pool', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id]);
    $parent = Post::factory()->create();
    $child = Post::factory()->create(['parent_id' => $parent->id]);
    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $child->id => ['sequence' => 2],
    ]);

    $this->withToken($token)
        ->deleteJson("/api/v1/pools/{$pool->ulid}/posts/{$parent->ulid}", [
            'with_children' => true,
        ])
        ->assertNoContent();

    expect($pool->refresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0)
        ->and(Post::query()->whereKey($child->id)->exists())->toBeTrue();
});

test('api reparents pool children for staff', function () {
    [$staff, $token] = poolStaffEditor();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $parent = Post::factory()->create(['user_id' => $staff->id]);
    $first = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $second = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $first->id => ['sequence' => 2],
        $second->id => ['sequence' => 3],
    ]);

    $this->withToken($token)
        ->deleteJson("/api/v1/pools/{$pool->ulid}/posts/{$parent->ulid}", [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertNoContent();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeFalse()
        ->and($first->refresh()->parent_id)->toBeNull()
        ->and($first->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id);
});

test('api forbids reparenting pool children for a regular user', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id]);
    $parent = Post::factory()->create(['user_id' => $user->id]);
    $first = Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);
    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $first->id => ['sequence' => 2],
    ]);

    $this->withToken($token)
        ->deleteJson("/api/v1/pools/{$pool->ulid}/posts/{$parent->ulid}", [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertForbidden();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeTrue();
});

test('api rejects a hidden post of a stranger but accepts the owner private post', function () {
    [$owner, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);

    $strangerPrivate = Post::factory()->private()->create();
    $ownPrivate = Post::factory()->private()->create(['user_id' => $owner->id]);

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $strangerPrivate->ulid])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['post_id' => __('common.post_not_found')]);

    // Тот же скрытый пост по числовому id — та же ошибка, без утечки.
    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $strangerPrivate->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['post_id' => __('common.post_not_found')]);

    expect($pool->posts()->whereKey($strangerPrivate->id)->exists())->toBeFalse();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $ownPrivate->ulid])
        ->assertCreated();

    expect($pool->posts()->whereKey($ownPrivate->id)->exists())->toBeTrue();
});

test('api accepts a lowercase ulid and rejects a soft-deleted post', function () {
    [$owner, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => strtolower($post->ulid)])
        ->assertCreated();

    $deleted = Post::factory()->create();
    $deleted->delete();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $deleted->ulid])
        ->assertStatus(422)
        ->assertJsonValidationErrors('post_id');

    expect($pool->posts()->count())->toBe(1);
});

test('an unknown post is rejected with 422', function () {
    [$user, $token] = poolEditor();
    $pool = Pool::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => 999999])
        ->assertStatus(422)
        ->assertJsonValidationErrors('post_id');
});

test('a stranger cannot change the pool', function () {
    [, $token] = poolEditor();
    $pool = Pool::factory()->create();
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $post->id])
        ->assertForbidden();
});
