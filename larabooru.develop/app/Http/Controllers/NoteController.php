<?php

namespace App\Http\Controllers;

use App\Actions\Notes\SaveNoteAction;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\NoteVersionResource;
use App\Models\Note;
use App\Models\Post;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Заметки (TZ_AI.md Фаза 7.9): создание/правка со страницы поста и модерация.
 *
 * Тело записи — заготовка `SaveNoteAction` (Фаза 6, геометрия через
 * `GeometryService`). Модерация — `notes.moderate` / `notes.delete`.
 */
final class NoteController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        // Право модерации — до запроса (`NotePolicy::moderate` требует экземпляр).
        abort_unless($request->user()->can('notes.moderate'), 403);

        $notes = Note::query()
            ->with(['user', 'post'])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('notes/Index', [
            'notes' => PaginationProps::wrap($notes, NoteResource::class),
            'can' => ['moderate' => (bool) $request->user()?->can('notes.moderate')],
        ]);
    }

    #[Authorize('create', Note::class)]
    public function store(StoreNoteRequest $request, Post $post, SaveNoteAction $action): RedirectResponse
    {
        $data = $request->validated();
        $data['post_id'] = $post->getKey();

        $action->execute($request->user(), null, $data);

        return back()->with('success', __('common.note_saved'));
    }

    #[Authorize('update', 'note')]
    public function update(UpdateNoteRequest $request, Note $note, SaveNoteAction $action): RedirectResponse
    {
        $action->execute($request->user(), $note, $request->validated());

        return back()->with('success', __('common.note_saved'));
    }

    #[Authorize('delete', 'note')]
    public function destroy(Note $note): RedirectResponse
    {
        $note->delete();

        return back()->with('success', __('common.deleted'));
    }

    /**
     * История версий заметки (JSON для редактора заметок, AI-Фаза 8).
     */
    public function versions(Request $request, Note $note): JsonResponse
    {
        abort_unless($request->user()?->can('view', $note), 403);

        $versions = NoteVersionResource::collection(
            $note->versions()->with('user')->orderByDesc('version')->get(),
        )->resolve();

        return response()->json(['data' => $versions]);
    }
}
