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

test('like wildcards in the query are stripped like in the web search', function () {
    Artist::factory()->create(['name' => 'alice']);
    Artist::factory()->create(['name' => 'alina']);

    // Н1 пост-ревью 2026-11-23: `_` — wildcard LIKE. Без очистки `al_ce` ушло бы
    // в запрос как шаблон и нашло бы «alice»; веб-поиск такие символы вырезает.
    $this->getJson('/api/v1/artists?q=al_ce')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // После очистки обычный термин ищется как раньше.
    $this->getJson('/api/v1/artists?q=alice')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'alice');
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
