<?php

namespace App\Http\Resources\JsonApi;

use App\Models\ModerationAction;
use Illuminate\Http\Request;

/**
 * Действие модератора (TZ_DEVELOPER.md 7.2: `/api/v1/admin/*`; AI-Фаза 5).
 */
final class ModerationActionResource extends JsonApiResource
{
    public function type(): string
    {
        return 'moderation_actions';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ModerationAction $action */
        $action = $this->resource;

        return [
            'id' => $action->id,
            'action' => $action->action,
            'subject_type' => $action->subject_type,
            'subject_id' => $action->subject_id,
            'reason' => $action->reason,
            'metadata' => $action->metadata,
            'created_at' => $action->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return ['actor' => UserResource::class];
    }
}
