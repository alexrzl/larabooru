<?php

namespace App\Policies;

use App\Models\Pool;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на пулы (TZ_DEVELOPER.md 5.2, ADR-0018).
 * Приватный пул видят только владелец и стафф.
 */
class PoolPolicy
{
    use ChecksRoles;

    public function view(?User $user, Pool $pool): bool
    {
        return $pool->is_public || $this->isStaff($user) || ($user !== null && $pool->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->can('pools.create');
    }

    public function update(User $user, Pool $pool): bool
    {
        return $user->can('pools.update')
            && ($pool->user_id === $user->id || $this->isStaff($user));
    }

    public function delete(User $user, Pool $pool): bool
    {
        return $user->can('pools.delete')
            && ($pool->user_id === $user->id || $this->isStaff($user));
    }
}
