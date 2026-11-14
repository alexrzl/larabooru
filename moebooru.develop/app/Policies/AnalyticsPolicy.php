<?php

namespace App\Policies;

use App\Models\User;

/**
 * Права на аналитику (TZ_DEVELOPER.md 5.2–5.3, ADR-0018).
 * Доступ только у админа.
 */
class AnalyticsPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('analytics.view');
    }

    public function view(User $user): bool
    {
        return $user->can('analytics.view');
    }
}
