<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostHierarchyService;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;

/**
 * Передача детей другому родителю без удаления (волна 24).
 *
 * Старый родитель остаётся на сайте и в пулах, но без детей; выбранный ребёнок
 * становится корнем, остальные дети переходят к нему.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function transferStaff(): User
{
    $user = User::factory()->create();
    $user->assignRole('moderator');

    return $user;
}

/**
 * @return array{staff: User, parent: Post, first: Post, second: Post}
 */
function transferFamily(): array
{
    $staff = transferStaff();
    $parent = Post::factory()->create(['user_id' => $staff->id, 'has_children' => true]);
    $first = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $second = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);

    return compact('staff', 'parent', 'first', 'second');
}

test('staff transfers all children to the chosen child', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first, 'second' => $second] = transferFamily();

    $pool = Pool::factory()->create(['user_id' => $staff->id]);
    $pool->posts()->attach([$parent->id => ['sequence' => 1], $first->id => ['sequence' => 2]]);

    $this->actingAs($staff)
        ->post(route('posts.transfer-children', $parent->ulid), [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertRedirect();

    expect($first->refresh()->parent_id)->toBeNull()
        ->and($first->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id)
        ->and($parent->refresh()->has_children)->toBeFalse()
        // Старый родитель остаётся на сайте и в пулах — просто без детей.
        ->and(Post::query()->whereKey($parent->id)->exists())->toBeTrue()
        ->and($pool->posts()->whereKey($parent->id)->exists())->toBeTrue()
        ->and($pool->posts()->whereKey($first->id)->exists())->toBeTrue();
});

test('a regular user cannot transfer children', function () {
    $user = User::factory()->create();
    $user->assignRole('user');
    $parent = Post::factory()->create(['user_id' => $user->id]);
    $first = Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

    $this->actingAs($user)
        ->post(route('posts.transfer-children', $parent->ulid), [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertForbidden();

    expect($first->refresh()->parent_id)->toBe($parent->id);
});

test('the new parent must be a child of the post', function () {
    ['staff' => $staff, 'parent' => $parent, 'first' => $first] = transferFamily();
    $stranger = Post::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($staff)
        ->post(route('posts.transfer-children', $parent->ulid), [
            'new_parent_ulid' => $stranger->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');

    expect($first->refresh()->parent_id)->toBe($parent->id);
});

test('a post without children cannot transfer them', function () {
    $staff = transferStaff();
    $post = Post::factory()->create(['user_id' => $staff->id]);
    $other = Post::factory()->create(['user_id' => $staff->id]);

    $this->actingAs($staff)
        ->post(route('posts.transfer-children', $post->ulid), [
            'new_parent_ulid' => $other->ulid,
        ])
        ->assertSessionHasErrors('new_parent_ulid');
});

test('reparentChildren rejects a soft-deleted new parent under the lock', function () {
    ['parent' => $parent, 'first' => $first, 'second' => $second] = transferFamily();

    $first->delete();

    expect(fn () => app(PostHierarchyService::class)
        ->reparentChildren((int) $parent->getKey(), (int) $first->getKey()))
        ->toThrow(InvalidArgumentException::class);

    expect($second->refresh()->parent_id)->toBe($parent->id)
        ->and(Post::withTrashed()->find($first->getKey())?->parent_id)->toBe($parent->id);
});

test('the page exposes the transfer ability only to staff with children', function () {
    ['staff' => $staff, 'parent' => $parent] = transferFamily();

    $this->actingAs($staff)
        ->get(route('posts.show', $parent->ulid))
        ->assertInertia(fn (Assert $page) => $page->where('can.transfer_children', true));

    $user = User::factory()->create();
    $user->assignRole('user');
    $this->actingAs($user)
        ->get(route('posts.show', $parent->ulid))
        ->assertInertia(fn (Assert $page) => $page->where('can.transfer_children', false));
});
