<?php

use App\Models\Tag;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7, батч C — Tags API (публичное чтение).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('the tag list returns tags with pagination meta', function () {
    Tag::factory()->count(3)->create(['category' => Tag::CATEGORY_GENERAL, 'post_count' => 5]);

    $this->getJson('/api/v1/tags')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
});

test('tags can be filtered by category', function () {
    Tag::factory()->create(['category' => Tag::CATEGORY_GENERAL]);
    Tag::factory()->create(['category' => Tag::CATEGORY_ARTIST]);

    $this->getJson('/api/v1/tags?category=artist')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.category', Tag::CATEGORY_ARTIST);
});

test('a tag is returned by slug', function () {
    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);

    $this->getJson('/api/v1/tags/cat-ears')
        ->assertOk()
        ->assertJsonPath('data.name', 'cat_ears');
});

test('an unknown slug returns 404', function () {
    $this->getJson('/api/v1/tags/does-not-exist')->assertNotFound();
});
