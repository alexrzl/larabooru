<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\FlaggedPostDetail;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Жалоба на пост (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * `moderation.queue` (moderator|admin).
 *
 * Payload: `{post_ulid, reason, flagged_at}`.
 */
final class PostFlagged implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly FlaggedPostDetail $flag) {}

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
        $this->flag->loadMissing('post');

        return [
            'post_ulid' => $this->flag->post->ulid,
            'reason' => $this->flag->reason,
            'flagged_at' => $this->flag->created_at?->toIso8601String(),
        ];
    }
}
