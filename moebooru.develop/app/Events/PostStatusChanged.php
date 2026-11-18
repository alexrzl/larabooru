<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Events\Concerns\BroadcastsOnPostChannel;
use App\Models\Post;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Смена статуса поста (TZ_DEVELOPER.md 6, ADR-0021) — канал `post.{postUlid}`.
 * Payload: `{post_ulid, status}`. Отправляет `PostObserver` (обработка загрузки).
 */
final class PostStatusChanged implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use BroadcastsOnPostChannel;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Post $post) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return $this->postChannel($this->post);
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'post_ulid' => $this->post->ulid,
            'status' => $this->post->status,
        ];
    }
}
