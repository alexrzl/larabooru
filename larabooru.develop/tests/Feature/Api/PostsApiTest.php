<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч B — Posts API: чтение, интеракции, правка.
 * (Удаление и голос «от имени писателя» — следующий срез вместе с upload.)
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function apiMember(array $abilities = ['posts.read', 'posts.write']): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', $abilities)->plainTextToken];
}

test('public list returns only active and public posts', function () {
    Post::factory()->count(2)->create();
    Post::factory()->create(['visibility' => Post::VISIBILITY_PRIVATE]);
    Post::factory()->create(['status' => Post::STATUS_PENDING]);

    $this->getJson('/api/v1/posts')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['per_page', 'next_cursor']]);
});

test('the post list can be filtered by tags', function () {
    // B5 ревью 2026-12-12: семантика как у веба — пробел между тегами значит «И»,
    // `-тег` исключает. Раньше `tags_array &&` давал «ИЛИ», и API отвечал не как веб.
    Post::factory()->create(['tags_array' => ['alpha'], 'tags_string' => 'alpha']);
    Post::factory()->create(['tags_array' => ['beta'], 'tags_string' => 'beta']);
    Post::factory()->create(['tags_array' => ['alpha', 'gamma'], 'tags_string' => 'alpha gamma']);

    $this->getJson('/api/v1/posts?tags=alpha')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/posts?tags=gamma')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.tags', ['alpha', 'gamma']);

    // «И»: оба тега обязательны — только пост с `alpha` и `gamma`.
    $this->getJson('/api/v1/posts?tags=alpha+gamma')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Исключение: `-gamma` убирает пост с обоими тегами.
    $this->getJson('/api/v1/posts?tags=alpha+-gamma')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.tags', ['alpha']);

    $this->getJson('/api/v1/posts?tags=missing')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Пустой параметр — фильтра нет (поведение «как раньше»).
    $this->getJson('/api/v1/posts?tags=')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('post detail is returned and private posts are not', function () {
    $post = Post::factory()->create();
    $hidden = Post::factory()->create(['visibility' => Post::VISIBILITY_PRIVATE]);

    $this->getJson("/api/v1/posts/{$post->ulid}")
        ->assertOk()
        ->assertJsonPath('data.ulid', $post->ulid);

    // Решение владельца 2026-12-13: скрытый пост в API — 403, как в вебе.
    $this->getJson("/api/v1/posts/{$hidden->ulid}")->assertForbidden();
});

test('voting requires the posts.write ability', function () {
    $post = Post::factory()->create();
    [, $readOnly] = apiMember(['posts.read']);

    $this->withToken($readOnly)
        ->postJson("/api/v1/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertForbidden();
});

test('favorite and flag endpoints work with a token', function () {
    $post = Post::factory()->create();
    [, $token] = apiMember();

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/favorite")
        ->assertCreated()
        ->assertJsonPath('data.is_favorited', true);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/flag", ['reason' => 'spam'])
        ->assertCreated();
});

test('the owner can update tags through the api', function () {
    [$user, $token] = apiMember();
    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/posts/{$post->ulid}", ['tags' => '1girl solo'])
        ->assertOk()
        ->assertJsonPath('data.tags.0.name', '1girl');
});

test('guests cannot reach interactive endpoints', function () {
    $post = Post::factory()->create();

    $this->postJson("/api/v1/posts/{$post->ulid}/vote", ['score' => 1])->assertUnauthorized();
    $this->postJson("/api/v1/posts/{$post->ulid}/favorite")->assertUnauthorized();
});
