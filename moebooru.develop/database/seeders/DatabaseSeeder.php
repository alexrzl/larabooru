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

        // Объёмные тестовые данные — только по явному флагу (dev):
        // `SEED_TEST_DATA=true php artisan db:seed` (config/seeding.php).
        if (config('seeding.test_data')) {
            // Курируемые аккаунты — до объёмных данных: они документированы в README,
            // и раньше создавались вручную, из-за чего `migrate:fresh --seed` их терял.
            $this->call(DemoUsersSeeder::class);
            $this->call(TestDataSeeder::class);
        }
    }
}
