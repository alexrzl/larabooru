<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на комментарии (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class CommentPolicy
{
    use ChecksRoles;

    public function view(?User $user, Comment $comment): bool
    {
        return ! $comment->is_spam || $this->isStaff($user);
    }

    public function create(User $user): bool
    {
        return $user->can('comments.create');
    }

    /**
     * Редактировать может только автор и только свой комментарий.
     */
    public function update(User $user, Comment $comment): bool
    {
        return (int) $comment->user_id === (int) $user->getKey();
    }

    /**
     * Удалить может автор комментария или стафф (при наличии `comments.delete`).
     */
    public function delete(User $user, Comment $comment): bool
    {
        return $user->can('comments.delete')
            && ($comment->user_id === $user->id || $this->isStaff($user));
    }

    /**
     * Модерация (спам, скрытие) — только модератор/админ.
     */
    public function moderate(User $user, Comment $comment): bool
    {
        return $user->can('comments.moderate');
    }
}
