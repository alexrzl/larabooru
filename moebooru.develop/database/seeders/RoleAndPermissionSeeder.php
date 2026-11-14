<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Роли и разрешения (TZ_DEVELOPER.md 5.2, полная матрица — ADR-0018).
 *
 * Роль `guest` в БД не создаётся: гость — это отсутствие авторизации (ADR-0002),
 * его права на чтение реализованы гейтами в App\Providers\AuthServiceProvider.
 */
class RoleAndPermissionSeeder extends Seeder
{
    public const GUARD = 'web';

    /** Все разрешения из TZ_DEVELOPER.md 5.2 (41). */
    public const PERMISSIONS = [
        'posts.view', 'posts.create', 'posts.update', 'posts.delete', 'posts.vote', 'posts.favorite', 'posts.flag',
        'comments.create', 'comments.delete', 'comments.moderate',
        'tags.view', 'tags.manage', 'tags.alias.manage', 'tags.alias.approve',
        'tags.implication.manage', 'tags.implication.approve',
        'artists.view', 'artists.manage',
        'pools.view', 'pools.create', 'pools.update', 'pools.delete',
        'notes.create', 'notes.update', 'notes.delete', 'notes.moderate',
        'dmails.view', 'dmails.create',
        'forum.view', 'forum.create', 'forum.moderate',
        'users.view', 'users.ban', 'users.role.update',
        'moderation.view.queue', 'moderation.resolve',
        'jobs.view', 'jobs.retry', 'jobs.cancel',
        'analytics.view',
        'settings.update',
    ];

    /** Разрешения уровня `user` (25). */
    public const USER_PERMISSIONS = [
        'posts.view', 'posts.create', 'posts.update', 'posts.vote', 'posts.favorite', 'posts.flag',
        'comments.create', 'comments.delete',
        'tags.view', 'tags.alias.manage', 'tags.implication.manage',
        'artists.view',
        'pools.view', 'pools.create', 'pools.update', 'pools.delete',
        'notes.create', 'notes.update', 'notes.delete',
        'dmails.view', 'dmails.create',
        'forum.view', 'forum.create',
        'jobs.view', 'jobs.cancel',
    ];

    /** Дополнительные разрешения модератора (13): всего у `moderator` — 38. */
    public const MODERATOR_PERMISSIONS = [
        'posts.delete', 'comments.moderate', 'tags.manage', 'tags.alias.approve', 'tags.implication.approve',
        'artists.manage', 'notes.moderate', 'forum.moderate',
        'users.view', 'users.ban',
        'moderation.view.queue', 'moderation.resolve',
        'jobs.retry',
    ];

    /** Разрешения только админа (3): всего у `admin` — 41. */
    public const ADMIN_PERMISSIONS = [
        'users.role.update', 'analytics.view', 'settings.update',
    ];

    /** Доступно гостю (ADR-0013: только чтение; проверяется гейтами). */
    public const GUEST_PERMISSIONS = [
        'posts.view', 'tags.view', 'artists.view', 'pools.view', 'forum.view',
    ];

    public function run(): void
    {
        // Кэш spatie мог быть заполнен при загрузке приложения (Gate/middleware),
        // поэтому сбрасываем его до и после создания разрешений.
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, self::GUARD);
        }

        $registrar->forgetCachedPermissions();

        Role::findOrCreate('user', self::GUARD)->syncPermissions(self::USER_PERMISSIONS);

        Role::findOrCreate('moderator', self::GUARD)->syncPermissions([
            ...self::USER_PERMISSIONS,
            ...self::MODERATOR_PERMISSIONS,
        ]);

        Role::findOrCreate('admin', self::GUARD)->syncPermissions(self::PERMISSIONS);

        $registrar->forgetCachedPermissions();
    }
}
