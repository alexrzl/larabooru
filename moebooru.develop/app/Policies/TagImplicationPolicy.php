<?php

namespace App\Policies;

use App\Models\TagImplication;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на импликации тегов (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class TagImplicationPolicy
{
    use ChecksRoles;

    public function viewAny(User $user): bool
    {
        return $user->can('tags.implication.manage') || $user->can('tags.implication.approve');
    }

    public function create(User $user): bool
    {
        return $user->can('tags.implication.manage');
    }

    public function approve(User $user, TagImplication $implication): bool
    {
        return $user->can('tags.implication.approve');
    }

    public function delete(User $user, TagImplication $implication): bool
    {
        return $user->can('tags.implication.manage')
            && ($implication->creator_id === $user->id || $this->isStaff($user));
    }
}
