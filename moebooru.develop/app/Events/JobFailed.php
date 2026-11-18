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
 * Задача очереди упала (TZ_DEVELOPER.md 6, ADR-0021) — приватный канал
 * `admin.dashboard` (только admin).
 *
 * Payload: `{job_task_ulid, queue, job_class, error_message}`.
 * Отправляет `App\Services\Media\JobFailureReporter` (Фаза 3.2).
 */
final class JobFailed implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly JobTask $task,
        public readonly string $queue,
        public readonly string $jobClass,
        public readonly ?string $errorMessage,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.dashboard')];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'job_task_ulid' => $this->task->ulid,
            'queue' => $this->queue,
            'job_class' => $this->jobClass,
            'error_message' => $this->errorMessage,
        ];
    }
}
