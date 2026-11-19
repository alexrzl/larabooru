<?php

namespace App\Http\Controllers;

use App\Actions\Notes\SaveNoteAction;
use App\Http\Requests\StoreNoteRequest;
use App\Models\Note;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;

/**
 * Заметки (TZ_AI.md Фаза 7.9): создание заметки со страницы поста.
 *
 * Тело записи — заготовка `SaveNoteAction` (Фаза 6, проверка геометрии через
 * `GeometryService`). Список заметок отдаёт `PostController::show`.
 */
final class NoteController extends Controller
{
    #[Authorize('create', Note::class)]
    public function store(StoreNoteRequest $request, Post $post, SaveNoteAction $action): RedirectResponse
    {
        $data = $request->validated();
        $data['post_id'] = $post->getKey();

        $action->execute($request->user(), null, $data);

        return back()->with('success', __('common.note_saved'));
    }
}
