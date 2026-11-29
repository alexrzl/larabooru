<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Глобальные props `HandleInertiaRequests` (TZ_DEVELOPER.md 10.2,
 * docs/props-contract.md): `auth.user`, `flash`, `locale`, `translations`, `name`.
 */
test('guests receive null auth user and global props', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('auth.user', null)
        ->where('flash.success', null)
        ->where('flash.error', null)
        ->where('flash.info', null)
        ->has('name')
        ->where('version', config('app.version'))
        ->has('locale')
        ->has('translations')
    );
});

test('authenticated user receives id, name, email, avatar, permissions and roles', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('admin');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', $user->name)
            ->where('auth.user.email', $user->email)
            ->where('auth.user.avatar', null)
            ->where('auth.user.permissions', fn ($permissions) => collect($permissions)->count() === 41
                && collect($permissions)->contains('posts.create'))
            ->where('auth.user.roles', ['admin'])
        );
});

test('flash messages are shared from the session', function () {
    $this->withSession([
        'success' => 'Сохранено',
        'error' => 'Ошибка',
        'info' => 'Инфо',
    ]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('flash.success', 'Сохранено')
        ->where('flash.error', 'Ошибка')
        ->where('flash.info', 'Инфо')
    );
});
