<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Note;
use Illuminate\Http\Request;

/**
 * Заметка (TZ_DEVELOPER.md 4.5: `type`, `geometry` (jsonb), `body`; AI-Фаза 5).
 */
final class NoteResource extends JsonApiResource
{
    public function type(): string
    {
        return 'notes';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Note $note */
        $note = $this->resource;

        return [
            'ulid' => $note->ulid,
            'post_id' => $note->post_id,
            // ULID поста для ссылок на странице модерации заметок (в API — relationship `post`).
            'post_ulid' => $note->relationLoaded('post') ? $note->post?->ulid : null,
            'version' => $note->version,
            'is_active' => (bool) $note->is_active,
            'type' => $note->type,
            'geometry' => $note->geometry,
            'body' => $note->body,
            'created_at' => $note->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'post' => PostResource::class,
            'user' => UserResource::class,
        ];
    }
}
