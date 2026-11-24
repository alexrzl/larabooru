<?php

use App\Models\IpBan;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * С2 пост-ревью 2026-11-23: IP-баны должны применяться к запросам.
 *
 * До правки `ip_bans` только записывались (`BanIpAction`), а middleware
 * `EnsureIpIsNotBanned` не существовало — бан был декоративным.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** Запрос с конкретного адреса (в тестах по умолчанию 127.0.0.1). */
function fromIp(string $ip): array
{
    return ['REMOTE_ADDR' => $ip];
}

test('banned IP is rejected on web routes with 403', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    IpBan::factory()->create([
        'ip_addr' => '203.0.113.7',
        'banned_by' => $admin->getKey(),
        'expires_at' => null,
    ]);

    $this->withServerVariables(fromIp('203.0.113.7'))
        ->get('/posts')
        ->assertStatus(403);
});

test('non-banned IP is not affected', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    IpBan::factory()->create([
        'ip_addr' => '203.0.113.9',
        'banned_by' => $admin->getKey(),
    ]);

    $this->withServerVariables(fromIp('198.51.100.1'))
        ->get('/posts')
        ->assertOk();
});

test('expired IP ban no longer applies', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    IpBan::factory()->create([
        'ip_addr' => '203.0.113.11',
        'banned_by' => $admin->getKey(),
        'expires_at' => now()->subHour(),
    ]);

    $this->withServerVariables(fromIp('203.0.113.11'))
        ->get('/posts')
        ->assertOk();
});

test('banned IP gets JSON 403 on API routes', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    IpBan::factory()->create([
        'ip_addr' => '203.0.113.13',
        'banned_by' => $admin->getKey(),
    ]);

    $this->withServerVariables(fromIp('203.0.113.13'))
        ->getJson('/api/v1/posts')
        ->assertStatus(403)
        ->assertJsonPath('message', __('common.ip_banned_notice'));
});

test('IP comparison is case-insensitive for IPv6', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    IpBan::factory()->create([
        'ip_addr' => '2001:db8::abcd',
        'banned_by' => $admin->getKey(),
    ]);

    expect(IpBan::activeFor('2001:DB8::ABCD'))->toBeTrue()
        ->and(IpBan::activeFor('2001:db8::1'))->toBeFalse();
});
