<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\Ban;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Пользователь забанен (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * забаненного `user.{userId}` (он видит причину и срок в интерфейсе).
 *
 * Payload: `{user_id, reason, expires_at, banned_by}`.
 */
final class UserBanned implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Ban $ban) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->ban->user_id)];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->ban->user_id,
            'reason' => $this->ban->reason,
            'expires_at' => $this->ban->expires_at?->toIso8601String(),
            'banned_by' => $this->ban->banned_by,
        ];
    }
}
