<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Dmail;
use Illuminate\Http\Request;

/**
 * Личное сообщение (TZ_DEVELOPER.md 7.2: `/api/v1/dmails`; AI-Фаза 5).
 */
final class DmailResource extends JsonApiResource
{
    public function type(): string
    {
        return 'dmails';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Dmail $dmail */
        $dmail = $this->resource;

        return [
            'ulid' => $dmail->ulid,
            'thread_id' => $dmail->thread_id,
            'from_id' => $dmail->from_id,
            'to_id' => $dmail->to_id,
            'body' => $dmail->body,
            'edited_at' => $dmail->edited_at?->toIso8601String(),
            'has_seen' => (bool) $dmail->has_seen,
            'from_name' => $dmail->relationLoaded('sender') ? $dmail->sender?->name : null,
            'created_at' => $dmail->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'thread' => DmailThreadResource::class,
            'sender' => UserResource::class,
            'recipient' => UserResource::class,
        ];
    }
}
