<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Notes\SaveNoteAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\NoteVersionResource;
use App\Models\Note;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Notes API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Заметки поста: публичный список активных, создание/правка — `ability:notes.write`
 * через `SaveNoteAction` (нормализация геометрии, `note_versions`, `NoteUpdated`),
 * удаление — политика `delete`, версии — история для редактора.
 */
final class NoteController extends Controller
{
    public function index(Post $post): JsonResponse
    {
        // Д3 пост-ревью: заметки поста подчиняются видимости поста.
        Gate::authorize('view', $post);

        $notes = $post->notes()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $notes->map(fn (Note $note): array => (new NoteResource($note))->resolve())->all(),
        ]);
    }

    public function store(Request $request, Post $post, SaveNoteAction $action): JsonResponse
    {
        // Нельзя размечать пост, которого не видишь (Д3/С10 пост-ревью).
        Gate::authorize('view', $post);

        $data = $request->validate([
            'type' => ['required', 'in:rectangle,point,polygon,link'],
            'geometry' => ['required', 'array'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['post_id'] = $post->getKey();

        $note = $action->execute($request->user(), null, $data);

        return response()->json(['data' => (new NoteResource($note))->resolve()], 201);
    }

    public function update(Request $request, Note $note, SaveNoteAction $action): JsonResponse
    {
        Gate::authorize('update', $note);

        $data = $request->validate([
            'type' => ['sometimes', 'in:rectangle,point,polygon,link'],
            'geometry' => ['sometimes', 'array'],
            'body' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $note = $action->execute($request->user(), $note, $data);

        return response()->json(['data' => (new NoteResource($note))->resolve()]);
    }

    public function destroy(Note $note): JsonResponse
    {
        Gate::authorize('delete', $note);

        $note->delete();

        return response()->json(null, 204);
    }

    public function versions(Note $note): JsonResponse
    {
        // Д3 пост-ревью: история версий — тот же уровень доступа, что и заметка
        // (`NotePolicy::view()` учитывает видимость родительского поста).
        Gate::authorize('view', $note);

        $versions = $note->versions()
            ->with('user')
            ->orderByDesc('version')
            ->get()
            ->map(fn (mixed $version): array => (new NoteVersionResource($version))->resolve())
            ->all();

        return response()->json(['data' => $versions]);
    }
}
