<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleAndPermissionSeeder::class);

        // Канонические теги по категориям (идемпотентно) — нужны и dev, и тестам.
        $this->call(TagCategorySeeder::class);

        // Идемпотентно: повторный `db:seed` не должен падать на unique(email)
        $testUser = User::where('email', 'test@example.com')->first()
            ?? User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        // Локально удобно иметь админа; в остальных окружениях — обычный пользователь.
        $testUser->assignRole(app()->environment('local') ? 'admin' : 'user');

        // Демо-аккаунты (raziel, kain, moebius, vorador, janos, catherine; пароль
        // `password`) документированы в README и нужны для входа на стенде, поэтому
        // создаются всегда — сидер идемпотентен. Раньше они были под флагом
        // `SEED_TEST_DATA`, и после `migrate:fresh --seed` вход «не работал».
        $this->call(DemoUsersSeeder::class);

        // Объёмные тестовые данные (50 постов, 20 тегов, 5 пулов) — только по флагу.
        if (config('seeding.test_data')) {
            $this->call(TestDataSeeder::class);
        }
    }
}
