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
     * Гость видит посты, кроме удалённых (ADR-0013: только чтение).
     */
    public function view(?User $user, Post $post): bool
    {
        return $post->status !== Post::STATUS_DELETED || $this->isStaff($user);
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
