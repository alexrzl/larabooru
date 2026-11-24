<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * С14 пост-ревью 2026-11-23: раньше в `local` дашборд открывался любому
     * авторизованному пользователю, а гость получал 200 (подтверждено на стенде).
     * Теперь доступ — только роль `admin` (spatie/laravel-permission,
     * TZ_DEVELOPER.md 5.2); окружение на доступ не влияет.
     * docs/dev-phase-01.md 1.4.4.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null): bool {
            return $user !== null && $user->hasRole('admin');
        });
    }
}
