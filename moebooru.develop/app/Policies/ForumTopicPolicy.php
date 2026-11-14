<?php

namespace App\Policies;

use App\Models\ForumTopic;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на темы форума (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class ForumTopicPolicy
{
    use ChecksRoles;

    public function view(?User $user, ForumTopic $topic): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('forum.create');
    }

    /**
     * Автор правит свою тему, пока она не закрыта; стафф — любую.
     */
    public function update(User $user, ForumTopic $topic): bool
    {
        if ($user->can('forum.moderate')) {
            return true;
        }

        return $user->can('forum.create')
            && $topic->creator_id === $user->id
            && ! $topic->is_locked;
    }

    public function moderate(User $user, ForumTopic $topic): bool
    {
        return $user->can('forum.moderate');
    }

    public function lock(User $user, ForumTopic $topic): bool
    {
        return $user->can('forum.moderate');
    }

    public function delete(User $user, ForumTopic $topic): bool
    {
        return $user->can('forum.moderate');
    }
}
