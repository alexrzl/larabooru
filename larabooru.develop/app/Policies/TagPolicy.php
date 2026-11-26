<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

/**
 * Права на теги (TZ_DEVELOPER.md 5.2, ADR-0018).
 * Читать теги может любой (включая гостя); менять — модератор/админ.
 */
class TagPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Tag $tag): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('tags.manage');
    }

    public function update(User $user, Tag $tag): bool
    {
        return $user->can('tags.manage');
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $user->can('tags.manage');
    }

    /**
     * История тега, откат, отключение и мягкое удаление — модераторы и админы.
     */
    public function manageHistory(User $user, Tag $tag): bool
    {
        return $user->can('tags.manage');
    }
}
