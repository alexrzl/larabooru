<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('seeder creates three roles and forty-one permissions', function () {
    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(41)
        ->and(Role::findByName('user')->permissions)->toHaveCount(25)
        ->and(Role::findByName('moderator')->permissions)->toHaveCount(38)
        ->and(Role::findByName('admin')->permissions)->toHaveCount(41);
});

test('matrix: user can create posts but cannot delete them or change roles', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    expect($user->can('posts.create'))->toBeTrue()
        ->and($user->can('posts.vote'))->toBeTrue()
        ->and($user->can('posts.delete'))->toBeFalse()
        ->and($user->can('users.ban'))->toBeFalse()
        ->and($user->can('users.role.update'))->toBeFalse();
});

test('matrix: moderator deletes posts and approves aliases but cannot change roles', function () {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    expect($moderator->can('posts.delete'))->toBeTrue()
        ->and($moderator->can('tags.alias.approve'))->toBeTrue()
        ->and($moderator->can('users.ban'))->toBeTrue()
        ->and($moderator->can('users.role.update'))->toBeFalse()
        ->and($moderator->can('analytics.view'))->toBeFalse();
});

test('matrix: admin has every permission', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect($admin->can('users.role.update'))->toBeTrue()
        ->and($admin->can('analytics.view'))->toBeTrue()
        ->and($admin->can('settings.update'))->toBeTrue()
        ->and($admin->can('posts.view'))->toBeTrue();
});

test('guest can view public content but cannot create anything', function () {
    expect(Gate::forUser(null)->allows('posts.view'))->toBeTrue()
        ->and(Gate::forUser(null)->allows('tags.view'))->toBeTrue()
        ->and(Gate::forUser(null)->allows('artists.view'))->toBeTrue()
        ->and(Gate::forUser(null)->allows('pools.view'))->toBeTrue()
        ->and(Gate::forUser(null)->allows('forum.view'))->toBeTrue()
        ->and(Gate::forUser(null)->allows('posts.create'))->toBeFalse()
        ->and(Gate::forUser(null)->allows('dmails.view'))->toBeFalse();
});

test('role middleware returns 403 for non-admins', function () {
    Route::middleware(['web', 'auth', 'role:admin'])->get('/test-admin-only', fn () => 'ok');

    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)->get('/test-admin-only')->assertForbidden();

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get('/test-admin-only')->assertOk();
});

test('permission middleware returns 403 without the permission', function () {
    Route::middleware(['web', 'auth', 'permission:users.ban'])->get('/test-ban-only', fn () => 'ok');

    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)->get('/test-ban-only')->assertForbidden();

    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    $this->actingAs($moderator)->get('/test-ban-only')->assertOk();
});

test('running the seeder twice does not duplicate roles or permissions', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(41);
});
