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
        'analytics.external.domain' => 'moebooru.example.com',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->hasAll(['analytics.enabled', 'analytics.provider', 'analytics.url', 'analytics.domain'])
            ->where('analytics.enabled', false)
            ->where('analytics.provider', 'plausible')
            ->where('analytics.url', 'https://plausible.example.com')
            ->where('analytics.domain', 'moebooru.example.com'));
});
