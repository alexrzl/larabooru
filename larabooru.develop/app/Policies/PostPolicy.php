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
     * Чтение поста (ADR-0013, ADR-0020): гость видит `public` и `unlisted`;
     * `private` — автор и стафф; всё, что не `active` (`pending`, `flagged`,
     * `deleted`) и мягко удалённое — только стафф (С9 пост-ревью 2026-11-23:
     * прямая ссылка обходила пре-модерацию и автофлаг).
     */
    public function view(?User $user, Post $post): bool
    {
        // Гость видит только `safe`-посты (согласовано 2026-11-28); автор и стафф
        // смотрят свои/любые посты по обычным правилам ниже.
        if ($user === null && $post->rating !== Post::RATING_SAFE) {
            return false;
        }

        if (! $this->isContentVisible($user, $post)) {
            return false;
        }

        // Автор видит свой пост в любом статусе: сразу после загрузки он
        // `pending`, и без этого правила редирект на пост давал 403.
        if ($user !== null && (int) $post->user_id === (int) $user->getKey()) {
            return true;
        }

        return $post->status === Post::STATUS_ACTIVE || $this->isStaff($user);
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

    /**
     * Передать детей другому родителю без удаления (волна 24): только стафф —
     * меняется глобальная иерархия, как и reparent в мастере удаления.
     */
    public function transferChildren(User $user, Post $post): bool
    {
        return $user->can('posts.update')
            && $this->isStaff($user)
            && $post->deleted_at === null;
    }

    public function vote(User $user, Post $post): bool
    {
        return $user->can('posts.vote') && $this->isContentVisible($user, $post);
    }

    public function favorite(User $user, Post $post): bool
    {
        return $user->can('posts.favorite') && $this->isContentVisible($user, $post);
    }

    public function flag(User $user, Post $post): bool
    {
        return $user->can('posts.flag') && $this->isContentVisible($user, $post);
    }

    /**
     * Видимость содержимого без учёта статуса: пост не удалён (мягко или
     * модерацией), а `private` доступен только автору и стаффу.
     *
     * Действия записи (`vote`/`favorite`/`flag`) проверяют именно это, а не
     * `view()`: `pending`/`flagged` должны доходить до Action, который отвечает
     * понятной ошибкой валидации, а не 403 (С10 пост-ревью; ср. `VoteTest`
     * «cannot vote for a post that is not active»). Накрутить счёт невидимого
     * поста всё равно нельзя — Action статус проверяет сам.
     */
    private function isContentVisible(?User $user, Post $post): bool
    {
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
}
