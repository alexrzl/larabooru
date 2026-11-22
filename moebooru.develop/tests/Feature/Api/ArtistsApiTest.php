<?php

use App\Models\Artist;
use App\Models\ArtistUrl;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * AI-Фаза 7, батч C — Artists API (публичное чтение).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('the artist list is public and can be searched', function () {
    Artist::factory()->create(['name' => 'alpha_artist']);
    Artist::factory()->create(['name' => 'beta_artist']);

    $this->getJson('/api/v1/artists')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);

    $this->getJson('/api/v1/artists?q=alpha')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'alpha_artist');
});

test('an artist is returned with its links', function () {
    $artist = Artist::factory()->create();
    ArtistUrl::query()->create(['artist_id' => $artist->id, 'url' => 'https://pixiv.net/en/artworks/1']);

    $this->getJson("/api/v1/artists/{$artist->ulid}")
        ->assertOk()
        ->assertJsonCount(1, 'data.urls')
        ->assertJsonPath('data.artist.ulid', $artist->ulid);
});

test('an unknown artist returns 404', function () {
    $this->getJson('/api/v1/artists/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertNotFound();
});
