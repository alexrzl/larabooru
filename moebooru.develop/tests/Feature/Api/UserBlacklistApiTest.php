<?php

use App\Models\User;
use App\Models\UserBlacklistedTag;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — чёрный список тегов пользователя (стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function blacklistAdmin(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('admin');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('staff reads an empty blacklist', function () {
    [, $token] = blacklistAdmin();
    $user = User::factory()->create();

    $this->withToken($token)
        ->getJson("/api/v1/users/{$user->id}/blacklist")
        ->assertOk()
        ->assertJsonPath('data.tags', []);
});

test('staff reads blacklisted tags', function () {
    [, $token] = blacklistAdmin();
    $user = User::factory()->create();
    UserBlacklistedTag::query()->create(['user_id' => $user->id, 'tags' => ['spoilers', 'gore']]);

    $this->withToken($token)
        ->getJson("/api/v1/users/{$user->id}/blacklist")
        ->assertOk()
        ->assertJsonPath('data.tags', ['spoilers', 'gore']);
});

test('a regular token cannot read the blacklist', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;
    $target = User::factory()->create();

    $this->withToken($token)->getJson("/api/v1/users/{$target->id}/blacklist")->assertForbidden();
});
