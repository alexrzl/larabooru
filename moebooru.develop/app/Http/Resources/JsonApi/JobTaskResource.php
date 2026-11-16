<?php

namespace App\Http\Resources\JsonApi;

use App\Models\JobTask;
use Illuminate\Http\Request;

/**
 * Задача очереди (TZ_DEVELOPER.md 7.2: `/api/v1/admin/job_tasks`; AI-Фаза 5).
 *
 * `data` отдаётся только стаффу (может содержать внутренние детали).
 */
final class JobTaskResource extends JsonApiResource
{
    public function type(): string
    {
        return 'job_tasks';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var JobTask $task */
        $task = $this->resource;

        $viewer = $request->user();
        $isStaff = $viewer !== null && ($viewer->hasRole('moderator') || $viewer->hasRole('admin'));

        return [
            'ulid' => $task->ulid,
            'type' => $task->type,
            'status' => $task->status,
            'progress' => $task->progress,
            'error_message' => $task->error_message,
            'data' => $this->when($isStaff, $task->data ?? []),
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return ['user' => UserResource::class];
    }
}
