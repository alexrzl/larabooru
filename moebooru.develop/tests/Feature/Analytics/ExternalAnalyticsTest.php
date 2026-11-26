<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Dev-Фаза 8.4 — внешняя аналитика (Plausible/Umami).
 *
 * Скрипт подключается фронтендом только если shared-prop `analytics.enabled`
 * истинный: конфиг включён **и** окружение prod (в тестах — false).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('external analytics config is shared but disabled outside production', function () {
    config([
        'analytics.external.enabled' => true,
        'analytics.external.provider' => 'plausible',
        'analytics.external.url' => 'https://plausible.example.com',
        'analytics.external.domain' => 'larabooru.example.com',
        // С15 пост-ревью 2026-11-23: SRI и allowlist хостов доезжают до фронта.
        'analytics.external.integrity' => 'sha384-abcdef',
        'analytics.external.allowed_hosts' => ['plausible.example.com'],
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->hasAll([
                'analytics.enabled', 'analytics.provider', 'analytics.url',
                'analytics.domain', 'analytics.integrity', 'analytics.allowed_hosts',
            ])
            ->where('analytics.enabled', false)
            ->where('analytics.provider', 'plausible')
            ->where('analytics.url', 'https://plausible.example.com')
            ->where('analytics.domain', 'larabooru.example.com')
            ->where('analytics.integrity', 'sha384-abcdef')
            ->where('analytics.allowed_hosts.0', 'plausible.example.com'));
});
