<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\User;

/**
 * Создание комментария (TZ_DEVELOPER.md 6.1, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: запись `comments` (+ `ip_addr`),
 * broadcast `CommentPosted` в `post.{ulid}`, при необходимости — счётчики.
 * Псевдокод не требуется: простое CRUD (TZ_DEVELOPER.md 11.2).
 *
 * @see docs/dev-phase-06.md
 */
final class StoreCommentAction
{
    public function execute(User $user, int $postId, string $body): Comment
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
