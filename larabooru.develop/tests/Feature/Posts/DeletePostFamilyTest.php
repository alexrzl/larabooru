<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Мастер удаления поста (волна 20): семья (оставить / новый родитель) и
 * действия по пулам (оставить / очистить / удалить). Без тела запроса DELETE
 * работает как раньше — дети отсоединяются, пулы не трогаются.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function deletionStaff(): User
{
    $user = User::factory()->create();
    $user->assignRole('moderator');

    return $user;
}

/**
 * @return array{staff: User, parent: Post, first: Post, second: Post}
 */
function deletionFamily(): array
{
    $staff = deletionStaff();

    $parent = Post::factory()->create(['user_id' => $staff->id, 'has_children' => true]);
    $first = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $second = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);

    return compact('staff', 'parent', 'first', 'second');
}

test('delete without body keeps the old behaviour', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first, 'second' => $second] = deletionFamily();

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid))
        ->assertRedirect();

    expect(Post::query()->whereKey($parent->id)->exists())->toBeFalse()
        ->and($first->refresh()->parent_id)->toBeNull()
        ->and($second->refresh()->parent_id)->toBeNull();
});

test('keeping the post in a pool recomputes its post_count', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id, 'post_count' => 2]);
    $pool->posts()->attach([$parent->id => ['sequence' => 1], $first->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid))
        ->assertRedirect();

    expect($pool->refresh()->post_count)->toBe(1)
        ->and($pool->posts()->whereKey($first->id)->exists())->toBeTrue();
});

test('a regular user cannot delete a post', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $parent = Post::factory()->create(['user_id' => $user->id, 'has_children' => true]);
    Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

    $this->actingAs($user)
        ->delete(route('posts.destroy', $parent->ulid))
        ->assertForbidden();

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue();
});

test('reparent makes the chosen child the new parent', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first, 'second' => $second] = deletionFamily();

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'family_action' => 'reparent',
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertRedirect();

    expect(Post::query()->whereKey($parent->id)->exists())->toBeFalse()
        ->and(Post::withTrashed()->find($parent->id)?->has_children)->toBeFalse()
        ->and($first->refresh()->parent_id)->toBeNull()
        ->and($first->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id);
});

test('reparent rejects a new parent that is not a child', function () {
    ['staff' => $staff, 'parent' => $parent] = deletionFamily();
    $stranger = Post::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'family_action' => 'reparent',
            'new_parent_ulid' => $stranger->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue();
});

test('reparent requires a new parent ulid', function () {
    ['staff' => $staff, 'parent' => $parent] = deletionFamily();

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), ['family_action' => 'reparent'])
        ->assertSessionHasErrors('new_parent_ulid');

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue();
});

test('clearing a pool keeps the pool and removes all its posts', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach([$parent->id => ['sequence' => 1], $first->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'pool_actions' => [
                ['ulid' => $pool->ulid, 'action' => 'clear'],
            ],
        ])
        ->assertRedirect();

    expect(Pool::query()->whereKey($pool->id)->exists())->toBeTrue()
        ->and($pool->refresh()->post_count)->toBe(0)
        ->and($pool->posts()->count())->toBe(0)
        ->and(Post::query()->whereKey($first->id)->exists())->toBeTrue();
});

test('deleting a pool keeps its posts', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach([$parent->id => ['sequence' => 1], $first->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'pool_actions' => [
                ['ulid' => $pool->ulid, 'action' => 'delete'],
            ],
        ])
        ->assertRedirect();

    expect(Pool::query()->whereKey($pool->id)->exists())->toBeFalse()
        ->and(Post::query()->whereKey($first->id)->exists())->toBeTrue();
});

test('pool actions work per pool and keep the rest untouched', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = deletionFamily();

    $cleared = Pool::factory()->create(['user_id' => $staff->id]);
    $kept = Pool::factory()->create(['user_id' => $staff->id]);
    $cleared->posts()->attach($parent->id, ['sequence' => 1]);
    $kept->posts()->attach([$parent->id => ['sequence' => 1], $first->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'pool_actions' => [
                ['ulid' => $cleared->ulid, 'action' => 'clear'],
                ['ulid' => $kept->ulid, 'action' => 'keep'],
            ],
        ])
        ->assertRedirect();

    expect($cleared->refresh()->post_count)->toBe(0)
        ->and($kept->posts()->count())->toBe(1)
        ->and($kept->posts()->whereKey($first->id)->exists())->toBeTrue();
});

test('pool action for a pool without the post is rejected', function () {
    ['staff' => $staff, 'parent' => $parent] = deletionFamily();
    $foreign = Pool::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'pool_actions' => [
                ['ulid' => $foreign->ulid, 'action' => 'clear'],
            ],
        ])
        ->assertSessionHasErrors('pool_actions.0.ulid');

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue()
        ->and($foreign->posts()->count())->toBe(0);
});

test('reparent and pool clear work in the same request', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first, 'second' => $second] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach([$parent->id => ['sequence' => 1], $second->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'family_action' => 'reparent',
            'new_parent_ulid' => $first->ulid,
            'pool_actions' => [
                ['ulid' => $pool->ulid, 'action' => 'clear'],
            ],
        ])
        ->assertRedirect();

    expect($first->refresh()->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id)
        ->and($pool->refresh()->post_count)->toBe(0)
        ->and(Post::query()->whereKey($parent->id)->exists())->toBeFalse();
});

test('reparent also moves a soft-deleted child', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = deletionFamily();
    $hidden = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $hidden->delete();

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'family_action' => 'reparent',
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertRedirect();

    expect(Post::withTrashed()->find($hidden->id)?->parent_id)->toBe($first->id)
        ->and($first->refresh()->parent_id)->toBeNull();
});

test('reparent and pool delete work in the same request', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first, 'second' => $second] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach($parent->id, ['sequence' => 1]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'family_action' => 'reparent',
            'new_parent_ulid' => $first->ulid,
            'pool_actions' => [
                ['ulid' => $pool->ulid, 'action' => 'delete'],
            ],
        ])
        ->assertRedirect();

    expect(Pool::query()->whereKey($pool->id)->exists())->toBeFalse()
        ->and($second->refresh()->parent_id)->toBe($first->id);
});

test('invalid body types are rejected', function () {
    ['staff' => $staff, 'parent' => $parent] = deletionFamily();

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), ['pool_actions' => 'nope'])
        ->assertSessionHasErrors('pool_actions');

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), ['family_action' => ['keep']])
        ->assertSessionHasErrors('family_action');

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue();
});

test('unknown pool action is rejected', function () {
    ['staff' => $staff, 'parent' => $parent] = deletionFamily();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach($parent->id, ['sequence' => 1]);

    $this->actingAs($staff)
        ->delete(route('posts.destroy', $parent->ulid), [
            'pool_actions' => [
                ['ulid' => $pool->ulid, 'action' => 'explode'],
            ],
        ])
        ->assertSessionHasErrors('pool_actions.0.action');

    expect(Post::query()->whereKey($parent->id)->exists())->toBeTrue();
});
