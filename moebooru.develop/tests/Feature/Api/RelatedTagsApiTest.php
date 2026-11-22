<?php

use App\Models\Post;
use App\Models\Tag;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7 — related tags API.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('related tags are returned for a tag', function () {
    $main = Tag::factory()->create(['name' => 'main_tag', 'slug' => 'main-tag']);
    $other = Tag::factory()->create(['name' => 'other_tag', 'slug' => 'other-tag']);
    $post = Post::factory()->create();
    $post->tags()->attach([$main->id, $other->id]);
    $post->forceFill(['tags_array' => ['main_tag', 'other_tag'], 'tags_string' => 'main_tag other_tag'])->save();

    $this->getJson('/api/v1/tags/main-tag/related')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

test('an unknown tag returns 404', function () {
    $this->getJson('/api/v1/tags/nope-tag/related')->assertNotFound();
});
