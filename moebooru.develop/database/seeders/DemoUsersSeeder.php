<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Курируемые демо-аккаунты стенда (см. README, «Тестовые аккаунты после сидинга»).
 *
 * Раньше герои создавались вручную в контейнере, поэтому `migrate:fresh --seed` их
 * не воспроизводил — после пересборки стенда документированный вход
 * `raziel@example.com` перестал работать. Сидер идемпотентен и **не использует
 * faker** (в prod-образе dev-зависимостей нет, поэтому годится и для демо-стенда).
 *
 * Запуск: `php artisan db:seed --class=DemoUsersSeeder --force` (или через
 * `DatabaseSeeder` при `SEED_TEST_DATA=true`). Пароль у всех — `password`.
 */
class DemoUsersSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, handle: string, role: string}>
     */
    protected const ACCOUNTS = [
        'raziel@example.com' => ['name' => 'Raziel', 'handle' => 'raziel', 'role' => 'admin'],
        'kain@example.com' => ['name' => 'Kain', 'handle' => 'kain', 'role' => 'moderator'],
        'moebius@example.com' => ['name' => 'Moebius', 'handle' => 'moebius', 'role' => 'user'],
        'vorador@example.com' => ['name' => 'Vorador', 'handle' => 'vorador', 'role' => 'user'],
        'janos@example.com' => ['name' => 'Janos', 'handle' => 'janos', 'role' => 'user'],
        'catherine@example.com' => ['name' => 'Catherine', 'handle' => 'catherine', 'role' => 'user'],
    ];

    public function run(): void
    {
        // Роли обязаны существовать до syncRoles() — сидер идемпотентен.
        $this->call(RoleAndPermissionSeeder::class);

        foreach (self::ACCOUNTS as $email => $data) {
            $user = User::query()->firstOrNew(['email' => $email]);

            // handle и email_verified_at заполняются только у новых записей:
            // поле `handle` уникально, а без подтверждённого e-mail MustVerifyEmail
            // не пускает пользователя дальше.
            $user->name = $data['name'];
            $user->handle = $user->handle ?: $data['handle'];
            $user->email_verified_at = $user->email_verified_at ?: Carbon::now();
            $user->password = Hash::make('password');
            $user->save();

            $user->syncRoles([$data['role']]);
        }

        $this->command?->info(
            'Демо-аккаунты (пароль password): '.implode(', ', array_keys(self::ACCOUNTS)),
        );
    }
}
