<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — настройки пользователя в API (только стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function settingsAdminToken(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('admin');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('staff can read user settings with defaults', function () {
    [, $token] = settingsAdminToken();
    $user = User::factory()->create();

    $this->withToken($token)
        ->getJson("/api/v1/users/{$user->id}/settings")
        ->assertOk()
        ->assertJsonPath('data.per_page', 20)
        ->assertJsonPath('data.default_image_size', 'sample')
        ->assertJsonPath('data.show_samples', true)
        ->assertJsonStructure(['data' => ['per_page', 'default_image_size', 'show_samples', 'hide_ads', 'receive_dmails', 'comment_filter']]);
});

test('a regular token cannot read settings', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;
    $target = User::factory()->create();

    $this->withToken($token)->getJson("/api/v1/users/{$target->id}/settings")->assertForbidden();
});
