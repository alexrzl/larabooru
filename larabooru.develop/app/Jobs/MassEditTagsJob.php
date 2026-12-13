<?php

namespace App\Jobs;

use App\Actions\Tags\MassEditTagsAction;
use App\Models\JobTask;
use App\Models\User;
use App\Support\Errors\ErrorText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Массовая правка тегов с прогрессом (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Прогресс пишется в `job_tasks` (`progress` 0..100, `status`: `pending` →
 * `completed`; при ошибке — `failed` через `failed()`), владелец — автор запроса,
 * поэтому страница загрузки получает обновления через `user.{id}.jobs`.
 */
#[Tries(1)]
#[Timeout(1800)]
final class MassEditTagsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  list<int>  $postIds
     * @param  list<string>  $add
     * @param  list<string>  $remove
     */
    public function __construct(
        public readonly int $jobTaskId,
        public readonly int $userId,
        public readonly array $postIds,
        public readonly array $add,
        public readonly array $remove,
    ) {
        // G5 ревью 2026-12-12: массовая правка — соединение `long`, очередь `tags`.
        $this->onConnection('long');
        $this->onQueue('tags');
    }

    public function uniqueId(): string
    {
        return sha1(implode(',', $this->postIds).'|'.implode(',', $this->add).'|'.implode(',', $this->remove));
    }

    public function handle(MassEditTagsAction $action): void
    {
        $task = JobTask::query()->find($this->jobTaskId);
        $user = User::query()->find($this->userId);

        if ($task === null || $user === null) {
            return;
        }

        $total = count($this->postIds);
        $processed = 0;

        foreach (array_chunk($this->postIds, 200) as $chunk) {
            $processed += $action->execute($user, $chunk, $this->add, $this->remove);

            $task->update([
                'progress' => $total === 0 ? 100 : min(100, (int) round($processed / $total * 100)),
            ]);
        }

        $task->update(['progress' => 100, 'status' => 'completed']);
    }

    public function failed(Throwable $exception): void
    {
        JobTask::query()->whereKey($this->jobTaskId)->update([
            'status' => JobTask::STATUS_FAILED,
            // С22 пост-ревью 2026-11-23: без маскировки абсолютные пути сервера
            // попадали в `job_tasks` и в админ-дашборд.
            'error_message' => ErrorText::sanitize($exception->getMessage()),
        ]);
    }
}
