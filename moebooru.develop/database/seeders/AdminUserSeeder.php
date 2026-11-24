<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Первый администратор prod-контура (TZ_DEVELOPER.md ФАЗА 12, docs/deploy.md).
 *
 * В prod-образе нет dev-зависимостей (`fakerphp/faker`, `laravel/tinker`), поэтому
 * тестовые сидеры и `php artisan tinker` там недоступны — администратор создаётся
 * этим сидером:
 *
 *   ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD='сильный-пароль' \
 *     php artisan db:seed --class=AdminUserSeeder --force
 *
 * Значения читаются через `getenv()` (не `env()`): команда запускается в уже
 * поднятом приложении, где репозиторий переменных окружения закеширован.
 * Без `ADMIN_PASSWORD` пароль генерируется и печатается один раз.
 * Идемпотентен: повторный запуск не создаёт дубликат, а обновляет пароль.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Роль нужна для assignRole() ниже; сидер ролей идемпотентен.
        $this->call(RoleAndPermissionSeeder::class);

        $email = (string) (getenv('ADMIN_EMAIL') ?: 'admin@example.com');
        $password = (string) getenv('ADMIN_PASSWORD');
        $generated = false;

        if ($password === '') {
            $password = Str::password(16);
            $generated = true;
        }

        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->name = (string) (getenv('ADMIN_NAME') ?: 'Administrator');
            $user->handle = $this->uniqueHandle($email);
            $user->email_verified_at = Carbon::now();
        }

        $user->password = Hash::make($password);
        $user->save();

        $user->assignRole('admin');

        $this->command?->info("Администратор: {$email} (роль admin)");

        if ($generated) {
            $this->command?->warn("ADMIN_PASSWORD не задан — сгенерирован пароль: {$password}");
        }
    }

    /**
     * Уникальный handle: часть e-mail до `@`, очищенная до допустимых символов.
     */
    protected function uniqueHandle(string $email): string
    {
        $base = Str::slug(Str::before($email, '@'), '_') ?: 'admin';
        $handle = Str::limit($base, 24, '');
        $suffix = 1;

        while (User::query()->where('handle', $handle)->exists()) {
            $handle = Str::limit($base, 20, '').'_'.$suffix;
            $suffix++;
        }

        return $handle;
    }
}
