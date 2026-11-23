<?php

use App\Models\Artist;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 (остаток) — создание и правка предложений алиасов/импликаций
 * и ссылки художника через API.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Токен модератора: роль `moderator` покрывает `tags.*.manage/approve`
 * и `artists.manage`, ability `admin` — доступ к админ-группе маршрутов.
 */
function tagModerator(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', ['tags.write', 'admin'])->plainTextToken];
}

test('a manager can propose an alias', function () {
    [, $token] = tagModerator();
    $source = Tag::factory()->create(['name' => 'nekomimi']);
    $target = Tag::factory()->create(['name' => 'cat_ears']);

    $this->withToken($token)
        ->postJson('/api/v1/tag-aliases', ['name' => 'Nekomimi', 'alias_id' => $target->id, 'reason' => 'синоним'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'nekomimi');

    $alias = TagAlias::query()->firstOrFail();

    expect($alias->is_pending)->toBeTrue()
        ->and($alias->alias_id)->toBe($target->id)
        ->and($alias->creator_id)->not->toBeNull();
});

test('an alias proposal can be corrected', function () {
    [$user, $token] = tagModerator();
    $target = Tag::factory()->create();
    $other = Tag::factory()->create();
    $alias = TagAlias::query()->create([
        'name' => 'old_name',
        'alias_id' => $target->id,
        'is_pending' => true,
        'creator_id' => $user->id,
    ]);

    $this->withToken($token)
        ->patchJson("/api/v1/tag-aliases/{$alias->id}", ['alias_id' => $other->id, 'reason' => 'уточнили'])
        ->assertOk()
        ->assertJsonPath('data.alias_id', $other->id);

    expect($alias->refresh()->is_pending)->toBeTrue();
});

test('a manager can propose an implication', function () {
    [, $token] = tagModerator();
    $predicate = Tag::factory()->create();
    $consequent = Tag::factory()->create();

    $this->withToken($token)
        ->postJson('/api/v1/tag-implications', [
            'predicate_id' => $predicate->id,
            'consequent_id' => $consequent->id,
        ])
        ->assertCreated();

    expect(TagImplication::query()->value('is_pending'))->toBeTrue();
});

test('an implication cannot point to itself', function () {
    [, $token] = tagModerator();
    $tag = Tag::factory()->create();

    $this->withToken($token)
        ->postJson('/api/v1/tag-implications', ['predicate_id' => $tag->id, 'consequent_id' => $tag->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('consequent_id');
});

test('a regular token cannot propose aliases', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['tags.write'])->plainTextToken;
    $target = Tag::factory()->create();

    $this->withToken($token)
        ->postJson('/api/v1/tag-aliases', ['name' => 'x', 'alias_id' => $target->id])
        ->assertForbidden();
});

test('artist links are listed and a new link is added', function () {
    [$user, $token] = tagModerator();
    $artist = Artist::factory()->create(['updater_id' => $user->id]);

    $this->getJson("/api/v1/artists/{$artist->ulid}/urls")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->withToken($token)
        ->postJson("/api/v1/artists/{$artist->ulid}/urls", ['url' => 'https://www.Pixiv.net/en/artworks/42/?utm_source=x'])
        ->assertCreated()
        ->assertJsonPath('data.normalized_url', 'https://pixiv.net/en/artworks/42');

    $this->getJson("/api/v1/artists/{$artist->ulid}/urls")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('a duplicate artist link is rejected', function () {
    [$user, $token] = tagModerator();
    $artist = Artist::factory()->create(['updater_id' => $user->id]);

    $this->withToken($token)->postJson("/api/v1/artists/{$artist->ulid}/urls", ['url' => 'https://twitter.com/a'])->assertCreated();

    $this->withToken($token)
        ->postJson("/api/v1/artists/{$artist->ulid}/urls", ['url' => 'https://twitter.com/a/'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('url');
});
