<?php

namespace App\Policies;

use App\Models\User;

/**
 * Права на пользователей (TZ_DEVELOPER.md 5.2–5.3, ADR-0018).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->can('users.view') || $user->id === $target->id;
    }

    /**
     * Бан — модератор/админ, но не самого себя.
     */
    public function ban(User $user, User $target): bool
    {
        return $user->can('users.ban') && $user->id !== $target->id;
    }

    /**
     * Смена роли — только админ (5.3), и не своя собственная.
     */
    public function updateRole(User $user, User $target): bool
    {
        return $user->can('users.role.update') && $user->id !== $target->id;
    }
}
