<?php

namespace App\Policies\Concerns;

use App\Models\User;

/**
 * Общие проверки для политик (docs/dev-phase-02.md 2.2).
 *
 * «Стафф» — модератор или админ: им разрешены действия над чужим контентом.
 */
trait ChecksRoles
{
    protected function isStaff(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['moderator', 'admin']);
    }
}
