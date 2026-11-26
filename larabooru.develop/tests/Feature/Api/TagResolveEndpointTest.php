<?php

use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;

/**
 * Предпросмотр применения тегов — `GET /api/v1/tags/resolve`.
 *
 * Форма поста показывает до сохранения: какие имена заменятся алиасами,
 * какие теги добавятся импликациями и какие создадутся впервые.
 */
test('resolve endpoint reports aliases, implications and unknown tags', function () {
    $base = Tag::factory()->create(['name' => 'long_hair', 'slug' => 'long-hair']);
    $implied = Tag::factory()->create(['name' => 'hair', 'slug' => 'hair']);

    TagImplication::factory()->create([
        'predicate_id' => $base->id,
        'consequent_id' => $implied->id,
        'is_pending' => false,
    ]);

    $target = Tag::factory()->create(['name' => 'blonde_hair', 'slug' => 'blonde-hair']);

    TagAlias::factory()->create([
        'name' => 'golden_hair',
        'alias_id' => $target->id,
        'is_pending' => false,
    ]);

    $this->getJson('/api/v1/tags/resolve?tags=golden_hair+long_hair+brand_new')
        ->assertOk()
        ->assertJsonPath('resolved.0', 'blonde_hair')
        ->assertJsonPath('aliases.0.from', 'golden_hair')
        ->assertJsonPath('aliases.0.to', 'blonde_hair')
        ->assertJsonPath('implications', ['hair'])
        ->assertJsonPath('unknown', ['brand_new']);
});

test('resolve endpoint returns empty result for empty input', function () {
    $this->getJson('/api/v1/tags/resolve?tags=')
        ->assertOk()
        ->assertJsonPath('resolved', [])
        ->assertJsonPath('aliases', [])
        ->assertJsonPath('implications', [])
        ->assertJsonPath('unknown', []);
});

test('resolve endpoint ignores pending aliases and implications', function () {
    $base = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    $implied = Tag::factory()->create(['name' => 'animal_ears', 'slug' => 'animal-ears']);

    TagImplication::factory()->create([
        'predicate_id' => $base->id,
        'consequent_id' => $implied->id,
        'is_pending' => true,
    ]);

    $target = Tag::factory()->create(['name' => 'kitty', 'slug' => 'kitty']);
    TagAlias::factory()->create([
        'name' => 'neko',
        'alias_id' => $target->id,
        'is_pending' => true,
    ]);

    $this->getJson('/api/v1/tags/resolve?tags=cat_ears+neko')
        ->assertOk()
        ->assertJsonPath('resolved', ['cat_ears', 'neko'])
        ->assertJsonPath('aliases', [])
        ->assertJsonPath('implications', []);
});
