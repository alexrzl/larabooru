<?php

use App\Models\Pool;
use App\Models\Post;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7, батч C — Pools API (публичное чтение).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('the pool list is public and paginated', function () {
    Pool::factory()->count(2)->create();

    $this->getJson('/api/v1/pools')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);
});

test('a pool is returned with its posts in sequence order', function () {
    $pool = Pool::factory()->create();
    $first = Post::factory()->create();
    $second = Post::factory()->create();

    $pool->posts()->attach($second->id, ['sequence' => 1]);
    $pool->posts()->attach($first->id, ['sequence' => 2]);

    $this->getJson("/api/v1/pools/{$pool->ulid}")
        ->assertOk()
        ->assertJsonCount(2, 'data.posts')
        ->assertJsonPath('data.posts.0.ulid', $second->ulid)
        ->assertJsonPath('data.pool.ulid', $pool->ulid);
});

test('an unknown pool returns 404', function () {
    $this->getJson('/api/v1/pools/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertNotFound();
});
