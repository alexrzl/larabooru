<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use App\Models\JobTask;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Прогресс длительной задачи (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * владельца задачи `user.{userId}.jobs`.
 *
 * Payload: `{job_task_ulid, type, status, progress}`.
 *
 * Продюсера пока нет: записи `job_tasks` создаются и обновляются на Фазе 6/10
 * (прогресс задач очереди). Класс готов к подключению.
 */
final class JobProgressUpdated implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly JobTask $task) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        // Задача без владельца (системная) никому не адресуется.
        return $this->task->user_id === null
            ? []
            : [new PrivateChannel('user.'.$this->task->user_id.'.jobs')];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'job_task_ulid' => $this->task->ulid,
            'type' => $this->task->type,
            'status' => $this->task->status,
            'progress' => (int) $this->task->progress,
        ];
    }
}
