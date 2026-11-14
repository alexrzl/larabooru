<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

/**
 * Email-верификация управляется переменной `FORTIFY_EMAIL_VERIFICATION`
 * (ADR-0013: local — off, staging/prod — on).
 *
 * Тесты не зависят от окружения: состояние фичи задаётся через config внутри теста,
 * а «включённый» сценарий пропускается, если маршрут верификации не зарегистрирован
 * (он создаётся только когда фича включена на старте приложения).
 */
test('email verification feature follows the environment flag', function () {
    $expected = filter_var(env('FORTIFY_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOL);

    expect(Features::enabled(Features::emailVerification()))->toBe($expected);
});

test('unverified user passes verified middleware when verification is disabled', function () {
    config(['fortify.features' => [Features::registration(), Features::resetPasswords()]]);

    $user = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk();
});

test('unverified user is redirected to verification notice when enabled', function () {
    if (! Route::has('verification.notice')) {
        $this->markTestSkipped('Маршрут верификации не зарегистрирован (FORTIFY_EMAIL_VERIFICATION=false).');
    }

    config(['fortify.features' => [Features::emailVerification()]]);

    $user = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect(route('verification.notice'));
});

test('hasVerifiedEmail respects the feature flag', function () {
    $user = User::factory()->create(['email_verified_at' => null]);

    config(['fortify.features' => [Features::registration(), Features::resetPasswords()]]);
    expect($user->hasVerifiedEmail())->toBeTrue();

    config(['fortify.features' => [Features::emailVerification()]]);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
