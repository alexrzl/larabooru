<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\Dmail;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Новое личное сообщение (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * получателя `user.{userId}`.
 *
 * Payload: `{dmail_ulid, thread_ulid, from: {id, name}, subject}`.
 * Тело письма в broadcast не попадает: получателю достаточно уведомления,
 * содержимое он читает на странице DMail.
 */
final class DmailReceived implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Dmail $dmail) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->dmail->to_id)];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->dmail->loadMissing(['thread', 'sender']);

        return [
            'dmail_ulid' => $this->dmail->ulid,
            'thread_ulid' => $this->dmail->thread->ulid,
            'from' => [
                'id' => $this->dmail->sender?->id,
                'name' => $this->dmail->sender?->name,
            ],
            'subject' => $this->dmail->thread->subject,
        ];
    }
}
