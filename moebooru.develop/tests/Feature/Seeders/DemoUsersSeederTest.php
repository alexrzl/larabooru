<?php

use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Демо-аккаунты стенда (README, «Тестовые аккаунты после сидинга»).
 *
 * История: героев когда-то создали вручную в контейнере, поэтому `migrate:fresh --seed`
 * их не воспроизводил и после пересборки стенда документированный вход
 * `raziel@example.com` перестал работать. Сидер делает набор воспроизводимым.
 */
test('demo users seeder creates the documented accounts with roles and is idempotent', function () {
    $this->seed(DemoUsersSeeder::class);

    $raziel = User::query()->where('email', 'raziel@example.com')->first();

    expect($raziel)->not->toBeNull()
        ->and($raziel->handle)->toBe('raziel')
        ->and($raziel->hasRole('admin'))->toBeTrue()
        ->and($raziel->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', (string) $raziel->password))->toBeTrue();

    expect(User::query()->where('email', 'kain@example.com')->first()?->hasRole('moderator'))->toBeTrue()
        ->and(User::query()->where('email', 'catherine@example.com')->first()?->hasRole('user'))->toBeTrue();

    // Повторный запуск: без дубликатов и без нарушений unique(email)/unique(handle).
    $this->seed(DemoUsersSeeder::class);

    expect(User::query()->whereIn('email', [
        'raziel@example.com',
        'kain@example.com',
        'catherine@example.com',
    ])->count())->toBe(3);
});
