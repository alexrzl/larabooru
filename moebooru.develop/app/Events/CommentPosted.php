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
 * Payload: `{post_ulid, comment_ulid, author: {id, name}, body, created_at}`.
 * Служебные поля (`ip_addr`, e-mail) на публичный канал не попадают.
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
        $this->comment->loadMissing(['post', 'user']);

        return [
            'post_ulid' => $this->comment->post->ulid,
            'comment_ulid' => $this->comment->ulid,
            'author' => [
                'id' => $this->comment->user?->id,
                'name' => $this->comment->user?->name,
            ],
            'body' => $this->comment->body,
            'created_at' => $this->comment->created_at?->toIso8601String(),
        ];
    }
}
