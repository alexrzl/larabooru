<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Логирование входа: `ip_logs` + `users.last_logged_in_at`
 * (TZ_DEVELOPER.md 2.1, TZ_AI.md 2.1).
 */
test('successful login writes ip_logs and last_logged_in_at', function () {
    $user = User::factory()->create();

    expect($user->last_logged_in_at)->toBeNull();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);

    $log = DB::table('ip_logs')->where('user_id', $user->id)->first();

    expect($log)->not->toBeNull()
        ->and($log->ip_addr)->toBe('127.0.0.1')
        ->and($user->refresh()->last_logged_in_at)->not->toBeNull();
});

test('failed login does not write ip_logs', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    expect(DB::table('ip_logs')->count())->toBe(0)
        ->and($user->refresh()->last_logged_in_at)->toBeNull();
});
