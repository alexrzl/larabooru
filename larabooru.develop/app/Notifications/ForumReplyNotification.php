<?php

namespace App\Notifications;

use App\Models\ForumPost;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Уведомление «вам ответили в теме форума» (канал `database`, бейдж в шапке).
 */
final class ForumReplyNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly ForumPost $reply,
        public readonly ForumPost $parent,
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
        $this->reply->loadMissing(['topic', 'creator']);

        return [
            'type' => 'forum_reply',
            'topic_ulid' => $this->reply->topic?->ulid,
            'forum_post_ulid' => $this->reply->ulid,
            'parent_post_ulid' => $this->parent->ulid,
            'author' => [
                'handle' => $this->reply->creator?->handle,
                'name' => $this->reply->creator?->name,
            ],
            'excerpt' => mb_substr(trim(strip_tags((string) $this->reply->body)), 0, 140),
            'url' => '/forum/'.$this->reply->topic?->ulid,
        ];
    }
}
