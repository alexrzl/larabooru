<?php

use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 11 / Dev-Фаза 6.7 — правка художника (последний `TODO` в коде).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function artistEditor(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', ['tags.write', 'admin'])->plainTextToken];
}

test('an artist can be updated through the web form', function () {
    [$user] = artistEditor();
    $artist = Artist::factory()->create(['name' => 'old_name', 'updater_id' => $user->id]);

    $this->actingAs($user)
        ->patch("/artists/{$artist->ulid}", [
            'name' => 'new_name',
            'urls' => ['https://www.Pixiv.net/en/artworks/7/?utm_source=x', 'https://twitter.com/artist'],
        ])
        ->assertRedirect();

    $artist->refresh();

    expect($artist->name)->toBe('new_name')
        ->and($artist->updater_id)->toBe($user->id)
        ->and($artist->urls()->count())->toBe(2)
        ->and($artist->urls()->where('normalized_url', 'https://pixiv.net/en/artworks/7')->exists())->toBeTrue();
});

test('removing a url from the form deletes it and duplicates are not created', function () {
    [$user] = artistEditor();
    $artist = Artist::factory()->create(['updater_id' => $user->id]);

    ArtistUrl::query()->create([
        'artist_id' => $artist->id,
        'url' => 'https://twitter.com/artist',
        'normalized_url' => 'https://twitter.com/artist',
    ]);

    $this->actingAs($user)
        ->patch("/artists/{$artist->ulid}", [
            'name' => (string) $artist->name,
            'urls' => ['https://twitter.com/artist/', 'https://twitter.com/artist'],
        ])
        ->assertRedirect();

    expect($artist->urls()->count())->toBe(1);
});

test('a plain user cannot update an artist', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $artist = Artist::factory()->create();

    $this->actingAs($user)
        ->patch("/artists/{$artist->ulid}", ['name' => 'hacked'])
        ->assertForbidden();
});
