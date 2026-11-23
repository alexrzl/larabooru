<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на посты (TZ_DEVELOPER.md 5.2–5.3, ADR-0018).
 * Абсолютные разрешения — через spatie; владение/стафф проверяются здесь.
 */
class PostPolicy
{
    use ChecksRoles;

    /**
     * Гость видит публичные и unlisted посты (ADR-0013, ADR-0020);
     * `private` — только автор и стафф; удалённые — только стафф.
     */
    public function view(?User $user, Post $post): bool
    {
        // Мягко удалённый пост (`SoftDeletes`) скрыт от всех, кроме стаффа: иначе
        // файл такого поста продолжает отдаваться по прямой ссылке (Д1, вектор 1).
        if ($post->trashed() && ! $this->isStaff($user)) {
            return false;
        }

        if ($post->status === Post::STATUS_DELETED && ! $this->isStaff($user)) {
            return false;
        }

        if ($post->visibility === Post::VISIBILITY_PRIVATE) {
            return $user !== null
                && ($post->user_id === $user->id || $this->isStaff($user));
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('posts.create');
    }

    /**
     * Редактировать можно свой пост; модератор/админ — любой.
     */
    public function update(User $user, Post $post): bool
    {
        return $user->can('posts.update')
            && ($post->user_id === $user->id || $this->isStaff($user));
    }

    /**
     * Удаление — только модератор/админ (5.3).
     */
    public function delete(User $user, Post $post): bool
    {
        return $user->can('posts.delete');
    }

    public function vote(User $user, Post $post): bool
    {
        return $user->can('posts.vote');
    }

    public function favorite(User $user, Post $post): bool
    {
        return $user->can('posts.favorite');
    }

    public function flag(User $user, Post $post): bool
    {
        return $user->can('posts.flag');
    }
}
