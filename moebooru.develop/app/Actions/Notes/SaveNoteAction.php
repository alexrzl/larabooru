<?php

namespace App\Actions\Notes;

use App\Events\NoteUpdated;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\User;
use App\Services\Notes\GeometryService;
use Illuminate\Support\Facades\DB;

/**
 * Сохранение заметки (TZ_DEVELOPER.md 6.3, ADR-0011, AI-Фаза 6).
 *
 * Создаёт заметку (`version = 1`) или обновляет существующую (версия + 1),
 * пишет снимок в `note_versions` (geometry + body + автор) и отправляет
 * `NoteUpdated` в `post.{ulid}`. Геометрия нормализуется `GeometryService`
 * (0..1, обрезка по границам изображения).
 *
 * @see docs/pseudocode/Notes/GeometryService.md
 */
final class SaveNoteAction
{
    public function __construct(private readonly GeometryService $geometry) {}

    /**
     * @param  array<string, mixed>  $data  результат `StoreNoteRequest`/`UpdateNoteRequest`
     */
    public function execute(User $user, ?Note $note, array $data): Note
    {
        $type = (string) ($data['type'] ?? ($note instanceof Note ? $note->type : Note::TYPE_RECTANGLE));
        $geometry = $this->geometry->normalize(
            (array) ($data['geometry'] ?? ($note instanceof Note ? $note->geometry : [])),
            $type,
        );

        $isNew = $note === null;

        $note = DB::transaction(function () use ($user, $note, $data, $type, $geometry, $isNew): Note {
            if ($isNew) {
                $note = Note::query()->create([
                    'post_id' => (int) ($data['post_id'] ?? 0),
                    'user_id' => $user->getKey(),
                    'version' => 1,
                    'is_active' => true,
                    'type' => $type,
                    'geometry' => $geometry,
                    'body' => $data['body'] ?? null,
                ]);
            } else {
                $note->update([
                    'type' => $type,
                    'geometry' => $geometry,
                    'body' => array_key_exists('body', $data) ? $data['body'] : $note->body,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $note->is_active,
                    'version' => (int) $note->version + 1,
                ]);
            }

            NoteVersion::query()->create([
                'note_id' => $note->getKey(),
                'version' => (int) $note->version,
                'user_id' => $user->getKey(),
                'geometry' => $note->geometry,
                'body' => $note->body,
            ]);

            return $note;
        });

        NoteUpdated::dispatch($note->refresh());

        return $note;
    }
}
