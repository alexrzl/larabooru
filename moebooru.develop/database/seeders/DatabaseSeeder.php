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

        // Идемпотентно: повторный `db:seed` не должен падать на unique(email)
        $testUser = User::where('email', 'test@example.com')->first()
            ?? User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        // Локально удобно иметь админа; в остальных окружениях — обычный пользователь.
        $testUser->assignRole(app()->environment('local') ? 'admin' : 'user');
    }
}
