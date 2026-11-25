<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Rate limiting маршрутов Fortify (TZ_DEVELOPER.md 9.2, docs/dev-phase-02.md 2.1):
 * `POST /register` и `POST /forgot-password` — 3 попытки в час с одного IP.
 *
 * Роли засеяны: успешная регистрация выдаёт роль `user` (Н4 пост-ревью).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    // Значения лимитов берутся из config/security.php, а локальный `.env` может
    // их поднять (для E2E). Тестам нужны боевые 3/час — пиним явно.
    config([
        'security.rate_limits.register_per_hour' => 3,
        'security.rate_limits.password_email_per_hour' => 3,
    ]);
});
test('registration is rate limited to three attempts per hour', function () {
    // Данные заведомо невалидные: проверяем именно лимитер, а не создание пользователя.
    // Inertia возвращает редирект с ошибками валидации (302), а не 422.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post('/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'x'])
            ->assertRedirect();
    }

    $this->post('/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'x'])
        ->assertStatus(429);
});

test('password reset link request is rate limited to three attempts per hour', function () {
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post('/forgot-password', ['email' => 'unknown@example.com'])
            ->assertStatus(302);
    }

    $this->post('/forgot-password', ['email' => 'unknown@example.com'])
        ->assertStatus(429);
});

test('rate limiter keys are registered', function () {
    expect(RateLimiter::limiter('register'))->not->toBeNull()
        ->and(RateLimiter::limiter('password-email'))->not->toBeNull()
        ->and(RateLimiter::limiter('login'))->not->toBeNull();
});

test('a successful registration is not blocked before the limit', function () {
    $this->post('/register', [
        'name' => 'Rate Limited User',
        'email' => 'rate-limited@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect();

    expect(User::where('email', 'rate-limited@example.com')->exists())->toBeTrue();
});
