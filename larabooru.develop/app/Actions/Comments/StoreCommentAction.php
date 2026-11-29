<?php

namespace App\Actions\Comments;

use App\Events\CommentPosted;
use App\Events\DmailReceived;
use App\Events\UserNotificationCreated;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\Post;
use App\Models\User;
use App\Notifications\CommentReplyNotification;
use App\Support\Posts\PostUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Создание комментария и ответа на комментарий (TZ_DEVELOPER.md 6, AI-Фаза 6).
 *
 * Ответы — один уровень: ответ на ответ прикрепляется к корневому комментарию.
 * Родитель обязан принадлежать тому же посту, иначе — ошибка валидации.
 *
 * Автору родителя приходит уведомление в интерфейсе (`CommentReplyNotification`,
 * канал `database` + broadcast `UserNotificationCreated`) и личное сообщение
 * (DMail + `DmailReceived`), если он не отключил их в настройках.
 *
 * Видимость поста проверяется здесь, а не только в контроллерах (B16): зная ULID
 * чужого `private`/`pending` поста, иначе можно было оставить комментарий и тем
 * самым разослать broadcast и уведомление. Политика `PostPolicy::view` разрешает
 * автору свой пост в любом статусе и стаффу — `pending`/`flagged`.
 */
final class StoreCommentAction
{
    public function execute(
        User $user,
        int $postId,
        string $body,
        ?string $ipAddr = null,
        ?string $parentUlid = null,
    ): Comment {
        $post = Post::query()->findOrFail($postId);

        // Единая точка проверки видимости для веба и API (B16). Авторизуем
        // именно переданного пользователя, а не «текущего» из контейнера.
        Gate::forUser($user)->authorize('view', $post);

        $parent = $this->resolveParent($post, $parentUlid);

        $comment = $post->comments()->create([
            'parent_id' => $parent?->getKey(),
            'user_id' => $user->getKey(),
            'body' => $body,
            'ip_addr' => $ipAddr,
        ]);

        CommentPosted::dispatch($comment);

        if ($parent !== null) {
            $this->notifyParentAuthor($user, $comment, $parent);
        }

        return $comment;
    }

    /**
     * Родитель из этого же поста. Для ответа на ответ берём его корень —
     * глубина вложенности всегда один уровень.
     */
    private function resolveParent(Post $post, ?string $parentUlid): ?Comment
    {
        if ($parentUlid === null || $parentUlid === '') {
            return null;
        }

        $parent = Comment::query()->where('ulid', $parentUlid)->first();

        if ($parent === null || (int) $parent->post_id !== (int) $post->getKey()) {
            throw ValidationException::withMessages([
                'parent_ulid' => __('common.comment_parent_invalid'),
            ]);
        }

        if ($parent->parent_id === null) {
            return $parent;
        }

        return Comment::query()->find($parent->parent_id) ?? $parent;
    }

    private function notifyParentAuthor(User $author, Comment $reply, Comment $parent): void
    {
        if ($parent->user_id === null) {
            return;
        }

        $recipient = User::query()->find($parent->user_id);

        if ($recipient === null || (int) $recipient->getKey() === (int) $author->getKey()) {
            return;
        }

        $recipient->notify(new CommentReplyNotification($reply, $parent));

        $notification = $recipient->notifications()->latest()->first();

        if ($notification !== null) {
            UserNotificationCreated::dispatch((int) $recipient->getKey(), [
                'notification_id' => $notification->id,
                'unread_count' => $recipient->unreadNotifications()->count(),
            ]);
        }

        if ($recipient->settings?->receive_dmails === false) {
            return;
        }

        $reply->loadMissing('post');
        $excerpt = mb_substr(trim(strip_tags((string) $reply->body)), 0, 200);
        $url = $reply->post === null
            ? url('/posts')
            : PostUrl::absolute($reply->post);

        $thread = DB::transaction(function () use ($author, $recipient, $excerpt, $url): Dmail {
            $thread = DmailThread::query()->create([
                'subject' => __('common.comment_reply_dmail_subject'),
                'creator_id' => $author->getKey(),
            ]);

            return Dmail::query()->create([
                'thread_id' => $thread->getKey(),
                'from_id' => $author->getKey(),
                'to_id' => $recipient->getKey(),
                'body' => __('common.comment_reply_dmail_body', ['excerpt' => $excerpt, 'url' => $url]),
                'has_seen' => false,
            ]);
        });

        DmailReceived::dispatch($thread);
    }
}
