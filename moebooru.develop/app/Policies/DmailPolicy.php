<?php

namespace App\Policies;

use App\Models\Dmail;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на личные сообщения (TZ_DEVELOPER.md 5.2, ADR-0018).
 * Чужую переписку не видит никто, кроме участников (и стаффа — для разбора жалоб).
 */
class DmailPolicy
{
    use ChecksRoles;

    public function view(User $user, Dmail $dmail): bool
    {
        return $user->can('dmails.view')
            && ($dmail->from_id === $user->id || $dmail->to_id === $user->id || $this->isStaff($user));
    }

    public function create(User $user): bool
    {
        return $user->can('dmails.create');
    }
}
