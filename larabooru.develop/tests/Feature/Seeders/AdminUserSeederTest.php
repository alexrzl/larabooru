<?php

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Администратор prod-контура (docs/deploy.md).
 *
 * В prod-образе нет dev-зависимостей, поэтому `artisan tinker` и тестовые сидеры
 * (`TestDataSeeder` использует faker) недоступны — первого админа создаёт этот сидер.
 */
test('admin seeder creates an administrator from the environment and is idempotent', function () {
    putenv('ADMIN_EMAIL=admin-seed@example.com');
    putenv('ADMIN_PASSWORD=seed-password-123');

    try {
        $this->seed(AdminUserSeeder::class);

        $user = User::query()->where('email', 'admin-seed@example.com')->first();

        expect($user)->not->toBeNull()
            ->and($user->hasRole('admin'))->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and(Hash::check('seed-password-123', (string) $user->password))->toBeTrue()
            ->and($user->handle)->not->toBeEmpty();

        // Повторный запуск: без дубликата, пароль обновлён.
        putenv('ADMIN_PASSWORD=seed-password-456');
        $this->seed(AdminUserSeeder::class);

        expect(User::query()->where('email', 'admin-seed@example.com')->count())->toBe(1)
            ->and(Hash::check('seed-password-456', (string) $user->fresh()->password))->toBeTrue();
    } finally {
        putenv('ADMIN_EMAIL');
        putenv('ADMIN_PASSWORD');
    }
});
