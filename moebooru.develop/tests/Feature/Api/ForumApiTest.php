<?php

use App\Models\ForumPost;
use App\Models\ForumTopic;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7, батч C — Forum API (публичное чтение).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('the forum index lists topics with sticky first', function () {
    ForumTopic::factory()->create(['title' => 'normal', 'is_sticky' => false]);
    ForumTopic::factory()->create(['title' => 'pinned', 'is_sticky' => true]);

    $this->getJson('/api/v1/forum_topics')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'pinned')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);
});

test('a topic is returned with its replies', function () {
    $topic = ForumTopic::factory()->create();
    ForumPost::factory()->count(2)->create(['topic_id' => $topic->id]);

    $this->getJson("/api/v1/forum_topics/{$topic->ulid}")
        ->assertOk()
        ->assertJsonCount(2, 'data.posts')
        ->assertJsonPath('data.topic.ulid', $topic->ulid);
});

test('an unknown topic returns 404', function () {
    $this->getJson('/api/v1/forum_topics/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertNotFound();
});
