<?php

use App\Models\User;
use Laravel\Fortify\Features;

/**
 * Email-верификация управляется переменной `FORTIFY_EMAIL_VERIFICATION`
 * (ADR-0013: local — off, staging/prod — on). В local-окружении (и в тестах)
 * фича выключена, поэтому неподтверждённый пользователь проходит middleware `verified`.
 */
test('email verification is disabled in the local environment', function () {
    expect(Features::enabled(Features::emailVerification()))->toBeFalse();
});

test('unverified user passes verified middleware while the feature is disabled', function () {
    $user = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk();
});

test('hasVerifiedEmail respects the feature flag', function () {
    $user = User::factory()->create(['email_verified_at' => null]);

    expect($user->hasVerifiedEmail())->toBeTrue();

    config(['fortify.features' => [Features::emailVerification()]]);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
