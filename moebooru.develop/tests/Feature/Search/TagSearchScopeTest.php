<?php

use App\Models\Tag;

/**
 * ФАЗА 4.1 — `Tag::scopeSearch`: префиксный полнотекст + pg_trgm
 * (TZ_DEVELOPER.md 4.1/4.4, docs/pseudocode/Tag/search.md).
 */
test('tag search finds tags by prefix', function () {
    $catEars = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'post_count' => 10]);
    Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes', 'post_count' => 50]);

    $found = Tag::query()->search('cat')->pluck('name')->all();

    expect($found)->toBe([$catEars->name]);
});

test('tag search tolerates typos through pg_trgm similarity', function () {
    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes']);

    $found = Tag::query()->search('cat_ers')->pluck('name')->all();

    expect($found)->toBe([$tag->name]);
});

test('tag search filters by category and orders exact match first', function () {
    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'category' => Tag::CATEGORY_GENERAL, 'post_count' => 5]);
    Tag::factory()->create(['name' => 'cat', 'slug' => 'cat', 'category' => Tag::CATEGORY_GENERAL, 'post_count' => 1]);
    Tag::factory()->create(['name' => 'cat_ears_artist', 'slug' => 'cat-ears-artist', 'category' => Tag::CATEGORY_ARTIST, 'post_count' => 99]);

    expect(Tag::query()->search('cat', Tag::CATEGORY_ARTIST)->pluck('name')->all())
        ->toBe(['cat_ears_artist'])
        ->and(Tag::query()->search('cat')->pluck('name')->first())->toBe('cat');
});

test('tag search with empty term returns nothing', function () {
    Tag::factory()->count(3)->create();

    expect(Tag::query()->search('   ')->count())->toBe(0)
        ->and(Tag::query()->search('')->count())->toBe(0);
});
