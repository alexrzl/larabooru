<?php

namespace App\Http\Resources\JsonApi;

use App\Models\DmailThread;
use Illuminate\Http\Request;

/**
 * Цепочка личных сообщений (TZ_DEVELOPER.md 7.2: `/api/v1/dmails`; AI-Фаза 5).
 */
final class DmailThreadResource extends JsonApiResource
{
    public function type(): string
    {
        return 'dmail_threads';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DmailThread $thread */
        $thread = $this->resource;

        return [
            'ulid' => $thread->ulid,
            'subject' => $thread->subject,
            'created_at' => $thread->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'creator' => UserResource::class,
            'dmails' => DmailResource::class,
        ];
    }
}
