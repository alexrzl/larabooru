<?php

namespace App\Services\Media;

use App\Models\JobTask;
use App\Models\User;
use App\Notifications\JobFailedNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Реакция на упавшую задачу (TZ_DEVELOPER.md 3.2, 6.5): отметка в `job_tasks`
 * и уведомление администраторов.
 */
final class JobFailureReporter
{
    public function report(?int $jobTaskId, string $jobName, ?Throwable $exception): void
    {
        $message = $exception?->getMessage() ?? 'Неизвестная ошибка';
        $short = mb_substr($message, 0, 2000);

        if ($jobTaskId !== null) {
            JobTask::query()->whereKey($jobTaskId)->update([
                'status' => JobTask::STATUS_FAILED,
                'error_message' => $short,
            ]);
        }

        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new JobFailedNotification($jobName, $short));
        }
    }
}
