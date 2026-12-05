<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Удаление поста из пула с опциями (волна 23): только пост, вместе с
 * дочерними, назначить нового родителя (глобально).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolRemovalStaff(): User
{
    $user = User::factory()->create();
    $user->assignRole('moderator');

    return $user;
}

/**
 * @return array{staff: User, pool: Pool, parent: Post, first: Post, second: Post}
 */
function poolRemovalFamily(): array
{
    $staff = poolRemovalStaff();
    $pool = Pool::factory()->create(['user_id' => $staff->id]);

    $parent = Post::factory()->create(['user_id' => $staff->id]);
    $first = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $second = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);

    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $first->id => ['sequence' => 2],
        $second->id => ['sequence' => 3],
    ]);

    return compact('staff', 'pool', 'parent', 'first', 'second');
}

test('removing only the parent keeps children and the global link', function () {
    ['staff' => $staff, 'pool' => $pool, 'parent' => $parent, 'first' => $first] = poolRemovalFamily();

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]))
        ->assertRedirect();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeFalse()
        ->and($pool->posts()->whereKey($first->id)->exists())->toBeTrue()
        ->and($first->refresh()->parent_id)->toBe($parent->id)
        ->and($pool->refresh()->post_count)->toBe(2);
});

test('with_children removes the parent and children in this pool only', function () {
    ['staff' => $staff, 'pool' => $pool, 'parent' => $parent, 'first' => $first] = poolRemovalFamily();

    $outside = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'with_children' => true,
        ])
        ->assertRedirect();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeFalse()
        ->and($pool->posts()->whereKey($first->id)->exists())->toBeFalse()
        ->and($pool->refresh()->post_count)->toBe(0)
        // Ребёнок вне пула не тронут и остаётся под родителем.
        ->and($outside->refresh()->parent_id)->toBe($parent->id);
});

test('reparent makes the chosen child the new parent and removes the old one from the pool', function () {
    ['staff' => $staff, 'pool' => $pool, 'parent' => $parent, 'first' => $first, 'second' => $second] = poolRemovalFamily();

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertRedirect();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeFalse()
        ->and($first->refresh()->parent_id)->toBeNull()
        ->and($first->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id)
        ->and($parent->refresh()->has_children)->toBeFalse()
        ->and($pool->posts()->whereKey($first->id)->exists())->toBeTrue()
        ->and($pool->refresh()->post_count)->toBe(2);
});

test('a new parent must be a child and belong to this pool', function () {
    ['staff' => $staff, 'pool' => $pool, 'parent' => $parent, 'first' => $first] = poolRemovalFamily();
    $stranger = Post::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'new_parent_ulid' => $stranger->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');

    // Ребёнок существует, но в другой пул не входит.
    $pool->posts()->detach($first->id);

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeTrue();
});

test('a regular pool owner cannot reparent on the server', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');

    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $first = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);

    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $first->id => ['sequence' => 2],
    ]);

    $this->actingAs($owner)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertForbidden();

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeTrue()
        ->and($first->refresh()->parent_id)->toBe($parent->id);
});

test('with_children and a new parent cannot be combined', function () {
    ['staff' => $staff, 'pool' => $pool, 'parent' => $parent, 'first' => $first] = poolRemovalFamily();

    $this->actingAs($staff)
        ->delete(route('pools.posts.destroy', [$pool->ulid, $parent->ulid]), [
            'with_children' => true,
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');

    expect($pool->posts()->whereKey($parent->id)->exists())->toBeTrue();
});
