<?php

namespace App\Actions\Comments;

use App\Events\CommentPosted;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;

/**
 * Создание комментария (TZ_DEVELOPER.md 6, AI-Фаза 6).
 *
 * Запись `comments` (+ `ip_addr` из контроллера — Action не зависит от `Request`),
 * broadcast `CommentPosted` в `post.{ulid}` (ADR-0021). Модерация комментариев
 * (спам, удаление) — `CommentController::moderate`/`destroy`.
 */
final class StoreCommentAction
{
    public function execute(User $user, int $postId, string $body, ?string $ipAddr = null): Comment
    {
        $post = Post::query()->findOrFail($postId);

        $comment = $post->comments()->create([
            'user_id' => $user->getKey(),
            'body' => $body,
            'ip_addr' => $ipAddr,
        ]);

        CommentPosted::dispatch($comment);

        return $comment;
    }
}
