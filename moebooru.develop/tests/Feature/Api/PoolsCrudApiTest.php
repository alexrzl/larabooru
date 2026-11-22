<?php

use App\Models\Pool;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — Pools API: CRUD.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function poolCrudUser(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['posts.write'])->plainTextToken];
}

test('a user creates a pool', function () {
    [$user, $token] = poolCrudUser();

    $this->withToken($token)
        ->postJson('/api/v1/pools', ['name' => 'Favourites', 'description' => 'best of'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Favourites');

    expect(Pool::query()->where('user_id', $user->id)->count())->toBe(1);
});

test('the owner updates the pool', function () {
    [$user, $token] = poolCrudUser();
    $pool = Pool::factory()->create(['user_id' => $user->id, 'name' => 'Old']);

    $this->withToken($token)
        ->patchJson("/api/v1/pools/{$pool->ulid}", ['name' => 'New', 'is_public' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'New');

    expect($pool->refresh()->is_public)->toBeFalse();
});

test('the owner deletes the pool', function () {
    [$user, $token] = poolCrudUser();
    $pool = Pool::factory()->create(['user_id' => $user->id]);

    $this->withToken($token)->deleteJson("/api/v1/pools/{$pool->ulid}")->assertNoContent();

    expect(Pool::query()->whereKey($pool->id)->exists())->toBeFalse();
});

test('a stranger cannot change the pool', function () {
    [, $token] = poolCrudUser();
    $pool = Pool::factory()->create(['name' => 'Old']);

    $this->withToken($token)
        ->patchJson("/api/v1/pools/{$pool->ulid}", ['name' => 'Hacked'])
        ->assertForbidden();
});
