<?php

use App\Models\Tag;

/**
 * AI-Фаза 4.4 — `GET /api/v1/tags/autocomplete` (TZ_DEVELOPER.md 4.1, 7.2).
 *
 * Поиск тегов — в `Tag::scopeSearch()` (префиксный `tsquery` + `pg_trgm`),
 * здесь HTTP-уровень: формат JSON:API, лимит подсказок, фильтр категории, доступ.
 */
test('autocomplete endpoint returns a json api collection of tags', function () {
    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'post_count' => 10]);

    $response = $this->getJson('/api/v1/tags/autocomplete?q=cat');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.api+json')
        ->assertJsonPath('data.0.type', 'tags')
        ->assertJsonPath('data.0.id', (string) $tag->id)
        ->assertJsonPath('data.0.attributes.name', 'cat_ears')
        ->assertJsonPath('data.0.attributes.category', Tag::CATEGORY_GENERAL)
        ->assertJsonPath('data.0.attributes.post_count', 10);
});

test('autocomplete endpoint finds tags by prefix only', function () {
    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes']);

    $this->getJson('/api/v1/tags/autocomplete?q=cat')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.name', 'cat_ears');
});

test('autocomplete endpoint tolerates typos through pg_trgm', function () {
    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes']);

    $this->getJson('/api/v1/tags/autocomplete?q=cat_ers')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.name', 'cat_ears');
});

test('autocomplete endpoint filters by category and puts exact match first', function () {
    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'post_count' => 5]);
    Tag::factory()->create(['name' => 'cat', 'slug' => 'cat', 'post_count' => 1]);
    Tag::factory()->create([
        'name' => 'cat_ears_artist',
        'slug' => 'cat-ears-artist',
        'category' => Tag::CATEGORY_ARTIST,
        'post_count' => 99,
    ]);

    $this->getJson('/api/v1/tags/autocomplete?q=cat&category='.Tag::CATEGORY_ARTIST)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.name', 'cat_ears_artist');

    $this->getJson('/api/v1/tags/autocomplete?q=cat')
        ->assertOk()
        ->assertJsonPath('data.0.attributes.name', 'cat')
        ->assertJsonCount(3, 'data');
});

test('autocomplete endpoint respects the limit parameter', function () {
    Tag::factory()->create(['name' => 'cat', 'slug' => 'cat', 'post_count' => 1]);
    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'post_count' => 50]);
    Tag::factory()->create(['name' => 'cat_tail', 'slug' => 'cat-tail', 'post_count' => 30]);

    $this->getJson('/api/v1/tags/autocomplete?q=cat&limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.name', 'cat');

    $this->getJson('/api/v1/tags/autocomplete?q=cat')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('autocomplete endpoint validates query, category and limit', function () {
    $this->getJson('/api/v1/tags/autocomplete')
        ->assertStatus(422)
        ->assertJsonValidationErrors('q');

    $this->getJson('/api/v1/tags/autocomplete?q='.str_repeat('a', 101))
        ->assertStatus(422)
        ->assertJsonValidationErrors('q');

    $this->getJson('/api/v1/tags/autocomplete?q=cat&category=nope')
        ->assertStatus(422)
        ->assertJsonValidationErrors('category');

    $this->getJson('/api/v1/tags/autocomplete?q=cat&limit=0')
        ->assertStatus(422)
        ->assertJsonValidationErrors('limit');

    $this->getJson('/api/v1/tags/autocomplete?q=cat&limit='.((int) config('api.autocomplete.max_limit') + 1))
        ->assertStatus(422)
        ->assertJsonValidationErrors('limit');
});

test('autocomplete endpoint rejects a blank query', function () {
    Tag::factory()->count(3)->create();

    // `TrimStrings` обрезает пробелы, поэтому пробельный ввод не проходит `required`.
    $this->getJson('/api/v1/tags/autocomplete?q='.urlencode('   '))
        ->assertStatus(422)
        ->assertJsonValidationErrors('q');
});

test('autocomplete endpoint follows the configured access mode', function () {
    $response = $this->getJson('/api/v1/tags/autocomplete?q=cat');

    config('api.public_read')
        ? $response->assertOk()
        : $response->assertUnauthorized();
});
