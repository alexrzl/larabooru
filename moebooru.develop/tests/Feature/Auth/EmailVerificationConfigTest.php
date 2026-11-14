<?php

use App\Models\User;

/**
 * Email-верификация: ADR-0013 — фича Fortify включена всегда (маршруты/UI),
 * а требование подтверждённого e-mail управляется ключом
 * `fortify.enforce_email_verification` (env `FORTIFY_EMAIL_VERIFICATION`):
 * local — false, staging/prod — true.
 *
 * Тесты не зависят от окружения: проверяется фактическое поведение при текущем флаге.
 */
function emailVerificationEnforced(): bool
{
    return (bool) config('fortify.enforce_email_verification', true);
}

test('hasVerifiedEmail follows the enforcement flag', function () {
    $user = User::factory()->create(['email_verified_at' => null]);

    expect($user->hasVerifiedEmail())->toBe(! emailVerificationEnforced());
});

test('verified email is always treated as verified', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    expect($user->hasVerifiedEmail())->toBeTrue();
});

test('verified middleware behaves according to the enforcement flag', function () {
    $user = User::factory()->create(['email_verified_at' => null]);

    $response = $this->actingAs($user)->get('/dashboard');

    if (emailVerificationEnforced()) {
        $response->assertRedirect(route('verification.notice'));
    } else {
        $response->assertOk();
    }
});
