<?php

namespace App\Providers;

use App\Models\AnalyticsEvent;
use App\Models\User;
use App\Policies\AnalyticsPolicy;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Авторизация: права гостя на чтение публичного контента (ADR-0013, ADR-0018).
 *
 * Разрешения авторизованных проверяет spatie/laravel-permission через Gate::before,
 * поэтому здесь объявлены только те abilities, которые должны быть доступны гостю.
 * Если у авторизованного пользователя разрешения нет — проверяется
 * checkPermissionTo(), чтобы гейт не открывал лишнего.
 */
class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Политика аналитики не привязана к модели по конвенции (AnalyticsPolicy
        // вместо AnalyticsEventPolicy) — регистрируем явно.
        Gate::policy(AnalyticsEvent::class, AnalyticsPolicy::class);

        foreach (RoleAndPermissionSeeder::GUEST_PERMISSIONS as $ability) {
            Gate::define($ability, function (?User $user) use ($ability): bool {
                return $user === null || $user->checkPermissionTo($ability);
            });
        }
    }
}
