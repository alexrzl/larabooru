<?php

use App\Models\Ban;
use App\Models\IpBan;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — Admin API: баны (только стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function staffAdminToken(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('admin');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('staff can list user bans', function () {
    [, $token] = staffAdminToken();
    Ban::factory()->count(2)->create(['reason' => 'spam']);

    $this->withToken($token)
        ->getJson('/api/v1/admin/bans')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']])
        ->assertJsonPath('data.0.reason', 'spam');
});

test('staff can list ip bans', function () {
    [, $token] = staffAdminToken();
    IpBan::factory()->create(['ip_addr' => '203.0.113.10']);

    $this->withToken($token)
        ->getJson('/api/v1/admin/ip-bans')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.ip_addr', '203.0.113.10');
});

test('a regular token cannot read admin bans', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/bans')->assertForbidden();
});
