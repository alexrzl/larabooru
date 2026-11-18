<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\Comment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Пометка комментария спамом (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * `moderation.queue`. Отдельной таблицы жалоб на комментарии в схеме нет,
 * поэтому событие отражает `comments.is_spam`.
 *
 * Payload: `{comment_ulid, post_ulid, reason, flagged_at}`.
 */
final class CommentFlagged implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly Comment $comment,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('moderation.queue')];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->comment->loadMissing('post');

        return [
            'comment_ulid' => $this->comment->ulid,
            'post_ulid' => $this->comment->post->ulid,
            'reason' => $this->reason,
            'flagged_at' => Carbon::now()->toIso8601String(),
        ];
    }
}
