<?php

namespace App\Policies;

use App\Models\TagAlias;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на алиасы тегов (TZ_DEVELOPER.md 5.2–5.3, ADR-0018).
 * Пользователи предлагают алиасы (`is_pending`), модераторы подтверждают.
 */
class TagAliasPolicy
{
    use ChecksRoles;

    public function viewAny(User $user): bool
    {
        return $user->can('tags.alias.manage') || $user->can('tags.alias.approve');
    }

    public function create(User $user): bool
    {
        return $user->can('tags.alias.manage');
    }

    public function approve(User $user, TagAlias $alias): bool
    {
        return $user->can('tags.alias.approve');
    }

    public function delete(User $user, TagAlias $alias): bool
    {
        return $user->can('tags.alias.manage')
            && ($alias->creator_id === $user->id || $this->isStaff($user));
    }
}
