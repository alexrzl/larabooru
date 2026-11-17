<?php

use App\Models\Favorite;
use App\Models\Post;
use App\Models\User;

/**
 * AI-Фаза 4.4 — `POST /api/v1/posts/search` (TZ_DEVELOPER.md 4.1, 7.2; ADR-0009).
 *
 * Логика поиска живёт в `PostSearchService` и покрыта своими тестами; здесь —
 * HTTP-уровень: формат JSON:API, курсорная пагинация, видимость и доступ.
 */
test('search endpoint returns a json api collection of posts', function () {
    $post = Post::factory()->withTags(['1girl', 'cat_ears'])->create(['rating' => Post::RATING_SAFE]);

    $response = $this->postJson('/api/v1/posts/search', ['tags' => ['1girl']]);

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.api+json')
        ->assertJsonPath('data.0.type', 'posts')
        ->assertJsonPath('data.0.id', $post->ulid)
        ->assertJsonPath('data.0.attributes.tags', ['1girl', 'cat_ears'])
        ->assertJsonPath('data.0.attributes.rating', Post::RATING_SAFE)
        ->assertJsonPath('data.0.attributes.is_favorited', false);
});

test('search endpoint applies boolean tag logic', function () {
    $keep = Post::factory()->withTags(['1girl', 'cat_ears'])->create();
    Post::factory()->withTags(['1girl', 'cat_ears', 'guro'])->create();
    Post::factory()->withTags(['1boy'])->create();

    $response = $this->postJson('/api/v1/posts/search', ['tags' => ['1girl', '-guro']]);

    $response->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $keep->ulid);
});

test('search endpoint searches fulltext in query parameter', function () {
    $match = Post::factory()->create([
        'tags_string' => '1girl',
        'source' => 'https://example.com/artwork',
    ]);
    Post::factory()->create(['tags_string' => '1boy', 'source' => null]);

    $this->postJson('/api/v1/posts/search', ['query' => 'example'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->ulid);
});

test('search endpoint hides private, unlisted and non-active posts', function () {
    $public = Post::factory()->withTags(['1girl'])->create();
    Post::factory()->withTags(['1girl'])->private()->create();
    Post::factory()->withTags(['1girl'])->unlisted()->create();
    Post::factory()->withTags(['1girl'])->pending()->create();

    $this->postJson('/api/v1/posts/search', ['tags' => ['1girl']])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $public->ulid);
});

test('search endpoint marks favorited posts for the authenticated user', function () {
    $post = Post::factory()->withTags(['1girl'])->create();
    $user = User::factory()->create();
    Favorite::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->postJson('/api/v1/posts/search', ['tags' => ['1girl']])
        ->assertOk()
        ->assertJsonPath('data.0.attributes.is_favorited', true);
});

test('search endpoint paginates by cursor with has_more and links', function () {
    Post::factory()->count(3)->withTags(['1girl'])->create();

    $first = $this->postJson('/api/v1/posts/search', ['tags' => ['1girl'], 'per_page' => 1]);

    $first->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonPath('meta.prev_cursor', null)
        ->assertJsonPath('links.next', fn ($url) => is_string($url));
});

test('search endpoint walks the cursor to the last page', function () {
    Post::factory()->count(3)->withTags(['1girl'])->create();

    $first = $this->postJson('/api/v1/posts/search', ['tags' => ['1girl'], 'per_page' => 1]);
    $second = $this->postJson('/api/v1/posts/search', [
        'tags' => ['1girl'],
        'per_page' => 1,
        'cursor' => $first->json('meta.next_cursor'),
    ]);

    expect($second->json('data.0.id'))->not->toBe($first->json('data.0.id'));

    $third = $this->postJson('/api/v1/posts/search', [
        'tags' => ['1girl'],
        'per_page' => 1,
        'cursor' => $second->json('meta.next_cursor'),
    ]);

    $third->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonPath('links.next', null);

    expect($third->json('data.0.id'))
        ->not->toBe($first->json('data.0.id'))
        ->not->toBe($second->json('data.0.id'));
});

test('search endpoint validates pagination and tag limits', function () {
    $this->postJson('/api/v1/posts/search', ['per_page' => 0])
        ->assertStatus(422)
        ->assertJsonValidationErrors('per_page');

    $this->postJson('/api/v1/posts/search', ['per_page' => (int) config('api.search.max_per_page') + 1])
        ->assertStatus(422)
        ->assertJsonValidationErrors('per_page');

    $this->postJson('/api/v1/posts/search', ['tags' => array_fill(0, 21, 'tag')])
        ->assertStatus(422)
        ->assertJsonValidationErrors('tags');
});

test('search endpoint follows the configured access mode', function () {
    $response = $this->postJson('/api/v1/posts/search', []);

    config('api.public_read')
        ? $response->assertOk()
        : $response->assertUnauthorized();
});
