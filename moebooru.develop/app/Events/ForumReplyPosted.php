<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\ForumPost;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Ответ в теме форума (TZ_DEVELOPER.md 6, ADR-0021) — публичный канал
 * `forum.topic.{topicUlid}`.
 *
 * Payload: `{topic_ulid, forum_post_ulid, parent_ulid, author: {handle, name}, body, created_at}`.
 *
 * Н15 пост-ревью 2026-11-23: канал `forum.topic.{ulid}` публичный, поэтому
 * внутренний `author.id` в payload не отдаётся (ADR-0021 п. 8). Публичный
 * идентификатор автора — `handle` (ADR-0023).
 */
final class ForumReplyPosted implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly ForumPost $forumPost) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        $this->forumPost->loadMissing('topic');

        return [new Channel('forum.topic.'.$this->forumPost->topic->ulid)];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->forumPost->loadMissing(['topic', 'creator']);

        return [
            'topic_ulid' => $this->forumPost->topic->ulid,
            'forum_post_ulid' => $this->forumPost->ulid,
            'parent_ulid' => $this->forumPost->parent?->ulid,
            'author' => [
                'handle' => $this->forumPost->creator?->handle,
                'name' => $this->forumPost->creator?->name,
            ],
            'body' => $this->forumPost->body,
            'created_at' => $this->forumPost->created_at?->toIso8601String(),
        ];
    }
}
