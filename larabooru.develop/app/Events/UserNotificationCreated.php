<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Новое уведомление в интерфейсе — приватный канал получателя `user.{userId}`.
 *
 * Payload: `{notification_id, unread_count}` — шапке достаточно обновить бейдж;
 * сами уведомления подтягиваются при открытии списка.
 */
final class UserNotificationCreated implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $payload = [],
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
        return $this->payload;
    }
}
