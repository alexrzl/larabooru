<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Middleware EnsureUserIsNotBanned (TZ_DEVELOPER.md 2.1, 6.5).
 * Активный бан — `expires_at = null` или в будущем; истёкший бан не блокирует.
 */
test('banned user is logged out and redirected to login', function () {
    $user = User::factory()->create();

    DB::table('bans')->insert([
        'user_id' => $user->id,
        'reason' => 'Тестовый бан',
        'expires_at' => null,
        'created_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('user with an expired ban can use the application', function () {
    $user = User::factory()->create();

    DB::table('bans')->insert([
        'user_id' => $user->id,
        'reason' => 'Старый бан',
        'expires_at' => now()->subDay(),
        'created_at' => now()->subWeek(),
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk();
});

test('guest is not affected by the ban middleware', function () {
    $this->get('/')->assertOk();
});

test('ban of another user does not affect the current user', function () {
    $banned = User::factory()->create();
    $active = User::factory()->create();

    DB::table('bans')->insert([
        'user_id' => $banned->id,
        'expires_at' => null,
        'created_at' => now(),
    ]);

    $this->actingAs($active)
        ->get('/dashboard')
        ->assertOk();
});
