<?php

use App\Models\User;
use App\Support\Security\PasswordPolicy;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * С12/С13/С14 и Н5 пост-ревью 2026-11-23: доступ к Horizon, CORS, Reverb и
 * парольная политика staging.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('horizon dashboard is closed to guests and regular users', function () {
    $this->get('/horizon')->assertForbidden();

    $user = tap(User::factory()->create())->assignRole('user');
    $this->actingAs($user)->get('/horizon')->assertForbidden();
});

test('horizon dashboard is open to admins', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get('/horizon')->assertOk();
});

test('reverb allows only configured origins and limits connections', function () {
    $origins = config('reverb.apps.apps.0.allowed_origins');

    // Reverb сравнивает `parse_url(Origin, PHP_URL_HOST)` через `Str::is()`,
    // поэтому в allowlist должны быть ХОСТЫ. Полный URL не совпадал ни с одним
    // origin, и сервер отклонял любое подключение (ошибка 4009, Dev-Фаза 11).
    expect($origins)->toBeArray()
        ->and($origins)->not->toContain('*')
        ->and($origins)->toContain(parse_url((string) config('app.url'), PHP_URL_HOST));

    foreach ($origins as $origin) {
        expect((string) $origin)->not->toStartWith('http://')
            ->and((string) $origin)->not->toStartWith('https://');
    }

    expect(config('reverb.apps.apps.0.rate_limiting.enabled'))->toBeTrue()
        ->and(config('reverb.apps.apps.0.max_connections'))->toBe(1000);
});

test('cors config is not a wildcard and covers the api', function () {
    expect(config('cors.allowed_origins'))->not->toContain('*')
        ->and(config('cors.paths'))->toContain('api/*')
        ->and(config('cors.supports_credentials'))->toBeFalse();
});

test('password policy is strict for staging and production only', function () {
    expect(PasswordPolicy::for('production'))->not->toBeNull()
        ->and(PasswordPolicy::for('staging'))->not->toBeNull()
        ->and(PasswordPolicy::for('local'))->toBeNull()
        ->and(PasswordPolicy::for('testing'))->toBeNull();

    expect(PasswordPolicy::for('staging')->toPasswordRulesString())->toContain('minlength: 12');
});
