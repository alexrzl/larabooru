<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostRailService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;

/**
 * Порядок постов в пуле (волна 21): родительский пост всегда первым,
 * остальные — по `pool_post.sequence`; добавление родителя ставит его на 1.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolOrderOwner(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('pool relation puts the parent post first regardless of sequence', function () {
    $owner = poolOrderOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);

    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $child = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);
    $other = Post::factory()->create(['user_id' => $owner->id]);

    $pool->posts()->attach([
        $child->id => ['sequence' => 1],
        $other->id => ['sequence' => 2],
        $parent->id => ['sequence' => 3],
    ]);

    expect($pool->posts()->pluck('posts.id')->all())
        ->toBe([$parent->id, $child->id, $other->id]);
});

test('adding a parent post puts it first and shifts the rest', function () {
    $owner = poolOrderOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);

    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $child = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);
    $other = Post::factory()->create(['user_id' => $owner->id]);

    $pool->posts()->attach([
        $child->id => ['sequence' => 1],
        $other->id => ['sequence' => 2],
    ]);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $parent->ulid])
        ->assertRedirect();

    expect($pool->posts()->pluck('posts.id')->all())
        ->toBe([$parent->id, $child->id, $other->id]);

    $parentPivot = $pool->posts()->whereKey($parent->id)->first()?->pivot?->sequence;

    expect($parentPivot)->toBe(1)
        ->and($pool->posts()->whereKey($child->id)->first()?->pivot?->sequence)->toBe(2)
        ->and($pool->posts()->whereKey($other->id)->first()?->pivot?->sequence)->toBe(3);
});

test('adding a non-parent post appends it to the end', function () {
    $owner = poolOrderOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);

    $first = Post::factory()->create(['user_id' => $owner->id]);
    $second = Post::factory()->create(['user_id' => $owner->id]);

    $pool->posts()->attach($first->id, ['sequence' => 1]);

    $this->actingAs($owner)
        ->post(route('pools.posts.store', $pool->ulid), ['post_id' => $second->ulid])
        ->assertRedirect();

    expect($pool->posts()->pluck('posts.id')->all())->toBe([$first->id, $second->id])
        ->and($pool->posts()->whereKey($second->id)->first()?->pivot?->sequence)->toBe(2);
});

test('the post rail reports the parent as position one', function () {
    $owner = poolOrderOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'is_public' => true]);

    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $child = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);

    $pool->posts()->attach([
        $child->id => ['sequence' => 1],
        $parent->id => ['sequence' => 2],
    ]);

    $request = Request::create('/posts/'.$parent->ulid);
    $rail = app(PostRailService::class)->pool($parent, $request);

    expect($rail['pool'])->not->toBeNull()
        ->and($rail['pool']['position'])->toBe(1)
        ->and($rail['pool']['posts'][0]['id'])->toBe($parent->id);
});

test('a post with only soft-deleted children is not forced first', function () {
    $owner = poolOrderOwner();
    $pool = Pool::factory()->create(['user_id' => $owner->id]);

    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $hidden = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);
    $hidden->delete();
    $other = Post::factory()->create(['user_id' => $owner->id]);

    $pool->posts()->attach([
        $other->id => ['sequence' => 1],
        $parent->id => ['sequence' => 2],
    ]);

    expect($pool->posts()->pluck('posts.id')->all())->toBe([$other->id, $parent->id]);
});

test('the API puts the parent first as well', function () {
    $user = poolOrderOwner();
    $token = $user->createToken('tests', ['posts.write'])->plainTextToken;
    $pool = Pool::factory()->create(['user_id' => $user->id]);

    $parent = Post::factory()->create(['user_id' => $user->id]);
    $child = Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

    $pool->posts()->attach($child->id, ['sequence' => 1]);

    $this->withToken($token)
        ->postJson("/api/v1/pools/{$pool->ulid}/posts", ['post_id' => $parent->id])
        ->assertCreated();

    expect($pool->posts()->pluck('posts.id')->all())->toBe([$parent->id, $child->id]);
});
