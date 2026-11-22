<?php

use App\Jobs\ApplyTagAliasJob;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — модерация тегов через API (staff-only).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function staffToken(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('moderator');

    return [$user, $user->createToken('tests', ['admin'])->plainTextToken];
}

test('a moderator approves an alias through the api', function () {
    Bus::fake([ApplyTagAliasJob::class]);

    [$user, $token] = staffToken();
    $target = Tag::factory()->create(['name' => 'cat_ears']);
    Tag::factory()->create(['name' => 'nekomimi']);
    $alias = TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => true, 'creator_id' => $user->id]);

    $this->withToken($token)
        ->postJson("/api/v1/tag-aliases/{$alias->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.is_pending', false);

    expect($alias->refresh()->is_pending)->toBeFalse();
    Bus::assertDispatched(ApplyTagAliasJob::class);
});

test('a moderator rejects an alias by deleting it', function () {
    [, $token] = staffToken();
    $target = Tag::factory()->create();
    $alias = TagAlias::query()->create(['name' => 'pending_one', 'alias_id' => $target->id, 'is_pending' => true]);

    $this->withToken($token)->deleteJson("/api/v1/tag-aliases/{$alias->id}")->assertNoContent();

    expect(TagAlias::query()->whereKey($alias->id)->exists())->toBeFalse();
});

test('an implication can be approved and rejected', function () {
    Bus::fake();
    [, $token] = staffToken();
    $a = Tag::factory()->create();
    $b = Tag::factory()->create();
    $implication = TagImplication::query()->create(['predicate_id' => $a->id, 'consequent_id' => $b->id, 'is_pending' => true]);

    $this->withToken($token)->postJson("/api/v1/tag-implications/{$implication->id}/approve")->assertOk();
    expect($implication->refresh()->is_pending)->toBeFalse();

    $this->withToken($token)->deleteJson("/api/v1/tag-implications/{$implication->id}")->assertNoContent();
    expect(TagImplication::query()->whereKey($implication->id)->exists())->toBeFalse();
});

test('a non-staff token cannot moderate tags', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['tags.write'])->plainTextToken;
    $target = Tag::factory()->create();
    $alias = TagAlias::query()->create(['name' => 'x', 'alias_id' => $target->id, 'is_pending' => true]);

    $this->withToken($token)->postJson("/api/v1/tag-aliases/{$alias->id}/approve")->assertForbidden();
});
