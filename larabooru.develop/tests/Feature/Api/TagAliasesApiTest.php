<?php

use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7, батч C — алиасы и импликации тегов в API (публичное чтение).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('only approved aliases are exposed', function () {
    $target = Tag::factory()->create(['name' => 'cat_ears']);
    Tag::factory()->create(['name' => 'nekomimi']);
    Tag::factory()->create(['name' => 'kitty']);

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => false]);
    TagAlias::query()->create(['name' => 'kitty', 'alias_id' => $target->id, 'is_pending' => true]);

    $this->getJson('/api/v1/tag-aliases')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'nekomimi')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);
});

test('only approved implications are exposed', function () {
    $a = Tag::factory()->create();
    $b = Tag::factory()->create();
    $c = Tag::factory()->create();

    TagImplication::query()->create(['predicate_id' => $a->id, 'consequent_id' => $b->id, 'is_pending' => false]);
    TagImplication::query()->create(['predicate_id' => $a->id, 'consequent_id' => $c->id, 'is_pending' => true]);

    $this->getJson('/api/v1/tag-implications')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.predicate_id', $a->id);
});

test('the lists are public and paginated', function () {
    $this->getJson('/api/v1/tag-implications?per_page=10')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 10);
});
