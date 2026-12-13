<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Шаг 5 ревью бэкенда (B5): API и веб — один слой запросов и видимости.
 *
 * Проверяется то, что раньше расходилось: автор видит свой `private` пост,
 * фильтры валидируются, удаление идёт через `DeletePostAction` (судьба детей).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function parityMember(array $abilities = ['posts.read', 'posts.write']): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', $abilities)->plainTextToken];
}

function parityStaff(array $abilities = ['posts.read', 'posts.write']): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', $abilities)->plainTextToken];
}

test('the author sees their own private post through the API', function () {
    [$author, $token] = parityMember();
    $post = Post::factory()->create([
        'user_id' => $author->getKey(),
        'visibility' => Post::VISIBILITY_PRIVATE,
    ]);

    $this->withToken($token)
        ->getJson("/api/v1/posts/{$post->ulid}")
        ->assertOk()
        ->assertJsonPath('data.ulid', $post->ulid);
});

test('a stranger gets 403 on a hidden post, like on the web', function () {
    [, $token] = parityMember();
    $post = Post::factory()->create(['visibility' => Post::VISIBILITY_PRIVATE]);

    $this->withToken($token)->getJson("/api/v1/posts/{$post->ulid}")->assertForbidden();
    $this->getJson("/api/v1/posts/{$post->ulid}")->assertForbidden();
});

test('search filters are validated instead of silently ignored', function () {
    Post::factory()->create();

    $this->getJson('/api/v1/posts?rating=nope')
        ->assertStatus(422)
        ->assertJsonValidationErrors('rating');

    $this->getJson('/api/v1/posts?sort=nope')
        ->assertStatus(422)
        ->assertJsonValidationErrors('sort');

    $this->getJson('/api/v1/posts?period=year')
        ->assertStatus(422)
        ->assertJsonValidationErrors('period');
});

test('rating and period filter the public list', function () {
    Post::factory()->create(['rating' => Post::RATING_SAFE]);
    Post::factory()->create(['rating' => Post::RATING_EXPLICIT]);
    Post::factory()->create(['rating' => Post::RATING_SAFE, 'created_at' => now()->subDays(40)]);

    $this->getJson('/api/v1/posts?rating=safe')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Гость видит только `safe` (guestSafe), поэтому `period=week` оставляет
    // один свежий пост из двух safe.
    $this->getJson('/api/v1/posts?period=week')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('deleting through the API reparents children like the web', function () {
    // Удаление поста — только стафф (`PostPolicy::delete`), как и в вебе.
    [$staff, $token] = parityStaff();

    $parent = Post::factory()->create(['user_id' => $staff->getKey()]);
    $first = Post::factory()->create(['user_id' => $staff->getKey(), 'parent_id' => $parent->getKey()]);
    $second = Post::factory()->create(['user_id' => $staff->getKey(), 'parent_id' => $parent->getKey()]);

    $this->withToken($token)
        ->deleteJson("/api/v1/posts/{$parent->ulid}", [
            'family_action' => 'reparent',
            'new_parent_ulid' => $first->ulid,
        ])
        ->assertNoContent();

    expect($parent->fresh()->trashed())->toBeTrue()
        ->and($first->fresh()->parent_id)->toBeNull()
        ->and($second->fresh()->parent_id)->toBe($first->getKey());
});

test('deleting through the API without a body detaches children', function () {
    [$staff, $token] = parityStaff();

    $parent = Post::factory()->create(['user_id' => $staff->getKey()]);
    $child = Post::factory()->create(['user_id' => $staff->getKey(), 'parent_id' => $parent->getKey()]);

    $this->withToken($token)
        ->deleteJson("/api/v1/posts/{$parent->ulid}")
        ->assertNoContent();

    expect($parent->fresh()->trashed())->toBeTrue()
        ->and($child->fresh()->parent_id)->toBeNull();
});
