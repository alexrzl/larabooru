<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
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
     * Доступ к дашборду: роль `admin` (spatie/laravel-permission, TZ_DEVELOPER.md 5.2);
     * в local — любой авторизованный, пока нет сидера ролей (AI-Фаза 4).
     * docs/dev-phase-01.md 1.4.4.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null): bool {
            if ($user === null) {
                return false;
            }

            if ($user->hasRole('admin')) {
                return true;
            }

            return app()->environment('local');
        });
    }
}
