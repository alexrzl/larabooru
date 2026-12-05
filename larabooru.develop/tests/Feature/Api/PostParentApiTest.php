<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Волна 10: связь «родитель/дочерние» через API v1.
 *
 * API использует тот же `UpdatePostRequest`, что и веб: нормализация id/ULID,
 * запрет «сам себе»/циклов, `Gate::view` на родителя и `deleted_at`. Удаление
 * ребёнка через API тоже пересчитывает `has_children` у родителя.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function parentApiMember(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['posts.read', 'posts.write'])->plainTextToken];
}

function parentApiStaff(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', ['posts.read', 'posts.write'])->plainTextToken];
}

test('api sets parent by ulid and updates has_children', function () {
    [$user, $token] = parentApiMember();

    $parent = Post::factory()->create(['user_id' => $user->id]);
    $child = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$child->ulid}", ['parent_id' => $parent->ulid])
        ->assertOk()
        ->assertJsonPath('data.parent_id', $parent->id);

    expect($parent->refresh()->has_children)->toBeTrue();
});

test('api transfers children to another parent for staff', function () {
    [$staff, $token] = parentApiStaff();
    $parent = Post::factory()->create(['user_id' => $staff->id, 'has_children' => true]);
    $first = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);
    $second = Post::factory()->create(['user_id' => $staff->id, 'parent_id' => $parent->id]);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$parent->ulid}/transfer-children", [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertNoContent();

    expect($first->refresh()->parent_id)->toBeNull()
        ->and($first->has_children)->toBeTrue()
        ->and($second->refresh()->parent_id)->toBe($first->id)
        ->and($parent->refresh()->has_children)->toBeFalse();
});

test('api forbids transferring children for a regular user', function () {
    [$user, $token] = parentApiMember();
    $parent = Post::factory()->create(['user_id' => $user->id]);
    $first = Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$parent->ulid}/transfer-children", [
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertForbidden();

    expect($first->refresh()->parent_id)->toBe($parent->id);
});

test('api accepts a lowercase ulid', function () {
    [$user, $token] = parentApiMember();

    $parent = Post::factory()->create(['user_id' => $user->id]);
    $child = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$child->ulid}", ['parent_id' => strtolower($parent->ulid)])
        ->assertOk();

    expect($child->refresh()->parent_id)->toBe($parent->id);
});

test('api rejects the post itself as parent', function () {
    [$user, $token] = parentApiMember();

    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$post->ulid}", ['parent_id' => $post->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('api rejects a descendant as parent (cycle)', function () {
    [$user, $token] = parentApiMember();

    $parent = Post::factory()->create(['user_id' => $user->id, 'has_children' => true]);
    $child = Post::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$parent->ulid}", ['parent_id' => $child->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    expect($parent->refresh()->parent_id)->toBeNull();
});

test('api does not expose a foreign private post as parent', function () {
    [$user, $token] = parentApiMember();

    $stranger = Post::factory()->private()->create();
    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$post->ulid}", ['parent_id' => $stranger->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('api rejects a soft-deleted parent', function () {
    [$user, $token] = parentApiMember();

    $removed = Post::factory()->create(['user_id' => $user->id]);
    $removed->delete();
    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$post->ulid}", ['parent_id' => $removed->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('api destroy of a child clears has_children on the parent', function () {
    [$staff, $token] = parentApiStaff();

    $parent = Post::factory()->create(['has_children' => true]);
    $child = Post::factory()->create(['parent_id' => $parent->id]);

    $this->withToken($token)
        ->deleteJson("/api/v1/posts/{$child->ulid}")
        ->assertNoContent();

    expect(Post::query()->whereKey($child->id)->exists())->toBeFalse();
    expect($parent->refresh()->has_children)->toBeFalse();
});

// Волна 11: API-путь удаления делает то же, что веб — дети родителя отсоединяются.

test('api destroy of a parent detaches its children', function () {
    [$staff, $token] = parentApiStaff();

    $parent = Post::factory()->create(['has_children' => true]);
    $first = Post::factory()->create(['parent_id' => $parent->id]);
    $second = Post::factory()->create(['parent_id' => $parent->id]);

    $this->withToken($token)
        ->deleteJson("/api/v1/posts/{$parent->ulid}")
        ->assertNoContent();

    expect(Post::query()->whereKey($parent->id)->exists())->toBeFalse();
    expect($first->refresh()->parent_id)->toBeNull();
    expect($second->refresh()->parent_id)->toBeNull();
});
