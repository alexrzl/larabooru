<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Новый пост совпал с подпиской на тег (TZ_DEVELOPER.md 6, ADR-0021) —
 * приватный канал подписчика `user.{userId}`.
 *
 * Payload: `{tag: {id, name}, post_ulid}`.
 */
final class TagSubscriptionMatch implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly int $userId,
        public readonly Tag $tag,
        public readonly Post $post,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->userId)];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tag' => [
                'id' => $this->tag->id,
                'name' => $this->tag->name,
            ],
            'post_ulid' => $this->post->ulid,
        ];
    }
}
