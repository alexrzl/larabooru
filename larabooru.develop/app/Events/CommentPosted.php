<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Events\Concerns\BroadcastsOnPostChannel;
use App\Models\Comment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Новый комментарий (TZ_DEVELOPER.md 6, ADR-0021) — канал `post.{postUlid}`.
 *
 * Payload: `{post_ulid, comment_ulid, parent_ulid, author: {handle, name}, body, created_at}`.
 * `parent_ulid` — ULID родительского комментария (ответы, один уровень) или `null`
 * у корневого (ADR-0021 п. 11). Служебные поля (`ip_addr`, e-mail) на публичный
 * канал не попадают.
 *
 * Н15 пост-ревью 2026-11-23: канал `post.{ulid}` публичный, поэтому внутренний
 * `author.id` в payload не отдаётся (ADR-0021 п. 8: внутренние id — только на
 * приватных каналах). Публичный идентификатор автора — `handle` (ADR-0023).
 */
final class CommentPosted implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use BroadcastsOnPostChannel;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Comment $comment) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        $this->comment->loadMissing(['post', 'user']);

        return $this->postChannel($this->comment->post);
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->comment->loadMissing(['post', 'user', 'parent']);

        return [
            'post_ulid' => $this->comment->post->ulid,
            'comment_ulid' => $this->comment->ulid,
            'parent_ulid' => $this->comment->parent?->ulid,
            'author' => [
                'handle' => $this->comment->user?->handle,
                'name' => $this->comment->user?->name,
            ],
            'body' => $this->comment->body,
            'created_at' => $this->comment->created_at?->toIso8601String(),
        ];
    }
}
