<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — Users API (только стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function adminToken(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('admin');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('the user list is available to staff only', function () {
    [, $token] = adminToken();
    $plain = User::factory()->create();
    $plain->assignRole('user');
    $plainToken = $plain->createToken('tests', ['posts.read'])->plainTextToken;

    $this->withToken($plainToken)->getJson('/api/v1/users')->assertForbidden();

    // Сброс закэшированного guard'а: контейнер живёт между запросами теста.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']])
        ->assertJsonPath('data.0.roles', ['admin']);
});

test('users can be searched by handle prefix', function () {
    [, $token] = adminToken();
    User::factory()->create(['name' => 'Raziel', 'handle' => 'raziel']);

    $this->withToken($token)
        ->getJson('/api/v1/users?q=raz')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.handle', 'raziel');
});

test('a user card is returned by id', function () {
    [, $token] = adminToken();
    $user = User::factory()->create(['handle' => 'gelu']);

    $this->withToken($token)
        ->getJson("/api/v1/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.handle', 'gelu')
        ->assertJsonPath('data.is_banned', false);
});
