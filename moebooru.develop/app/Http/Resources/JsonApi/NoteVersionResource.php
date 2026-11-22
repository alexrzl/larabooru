<?php

namespace App\Http\Resources\JsonApi;

use App\Models\NoteVersion;
use Illuminate\Http\Request;

/**
 * Версия заметки (TZ_DEVELOPER.md 4.5, AI-Фаза 8: `NoteController::versions`).
 */
final class NoteVersionResource extends JsonApiResource
{
    public function type(): string
    {
        return 'note_versions';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var NoteVersion $version */
        $version = $this->resource;

        return [
            'id' => $version->id,
            'version' => $version->version,
            'geometry' => $version->geometry,
            'body' => $version->body,
            'user' => $version->relationLoaded('user') && $version->user !== null
                ? ['id' => $version->user->id, 'name' => $version->user->name]
                : null,
            'created_at' => $version->created_at?->toIso8601String(),
        ];
    }
}
