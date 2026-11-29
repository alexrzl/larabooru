<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Support\Posts\PostUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Уведомление «вам ответили на комментарий» (канал `database`, бейдж в шапке).
 *
 * Пара «ответ + родитель» передаётся готовыми объектами: уведомление не должно
 * дозагружать пост и автора в момент сериализации в очереди.
 */
final class CommentReplyNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Comment $reply,
        public readonly Comment $parent,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->reply->loadMissing(['post', 'user']);

        return [
            'type' => 'comment_reply',
            'post_ulid' => $this->reply->post?->ulid,
            'comment_ulid' => $this->reply->ulid,
            'parent_comment_ulid' => $this->parent->ulid,
            'author' => [
                'handle' => $this->reply->user?->handle,
                'name' => $this->reply->user?->name,
            ],
            'excerpt' => mb_substr(trim(strip_tags((string) $this->reply->body)), 0, 140),
            'url' => $this->reply->post === null
                ? '/posts'
                : PostUrl::path($this->reply->post),
        ];
    }
}
