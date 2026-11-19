<?php

namespace App\Actions\Notes;

use App\Models\Note;
use App\Models\User;

/**
 * Создание или обновление заметки (TZ_DEVELOPER.md 6.6, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: проверка геометрии через
 * `App\Services\Notes\GeometryService`, запись `notes` + версии в
 * `note_versions`, broadcast `NoteUpdated`.
 *
 * @see docs/pseudocode/Notes/SaveNoteAction.md
 * @see docs/dev-phase-06.md
 */
final class SaveNoteAction
{
    /**
     * @param  array<string, mixed>  $data  результат `StoreNoteRequest`/`UpdateNoteRequest`
     */
    public function execute(User $user, ?Note $note, array $data): Note
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
