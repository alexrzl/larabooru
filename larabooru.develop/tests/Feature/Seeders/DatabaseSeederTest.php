<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Демо-аккаунты из README (`raziel`, `kain`, …) должны появляться при обычном
 * `db:seed`/`migrate:fresh --seed`, без флага `SEED_TEST_DATA`: раньше они были
 * под флагом, и после пересоздания БД вход на стенде «не работал».
 */
test('the database seeder always creates the documented demo accounts', function () {
    $this->seed(DatabaseSeeder::class);

    $accounts = [
        'raziel@example.com' => 'admin',
        'kain@example.com' => 'moderator',
        'moebius@example.com' => 'user',
        'vorador@example.com' => 'user',
        'janos@example.com' => 'user',
        'catherine@example.com' => 'user',
    ];

    foreach ($accounts as $email => $role) {
        $user = User::query()->where('email', $email)->first();

        expect($user)->not->toBeNull()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and(Hash::check('password', (string) $user->password))->toBeTrue()
            ->and($user->hasRole($role))->toBeTrue();
    }

    // Объёмные данные — только по флагу: без `SEED_TEST_DATA` постов нет.
    expect(Post::query()->count())->toBe(0);
});
