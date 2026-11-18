<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Events\Concerns\BroadcastsOnPostChannel;
use App\Models\Note;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Заметка на посте создана или изменена (TZ_DEVELOPER.md 6, ADR-0021) —
 * канал `post.{postUlid}`. Payload: `{post_ulid, note_ulid, version, is_active}`.
 */
final class NoteUpdated implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use BroadcastsOnPostChannel;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Note $note) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        $this->note->loadMissing('post');

        return $this->postChannel($this->note->post);
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->note->loadMissing('post');

        return [
            'post_ulid' => $this->note->post->ulid,
            'note_ulid' => $this->note->ulid,
            'version' => $this->note->version,
            'is_active' => (bool) $this->note->is_active,
        ];
    }
}
