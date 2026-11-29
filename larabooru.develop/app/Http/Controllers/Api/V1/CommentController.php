<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Comments\StoreCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Comments API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Список комментариев поста — публично; создание — `ability:posts.write`
 * через `StoreCommentAction` (broadcast `CommentPosted`); удаление — политика
 * `delete` (автор/стафф), считает счётчики через существующий веб-путь.
 */
final class CommentController extends Controller
{
    /** B1/ADR-0009: курсорная пагинация вместо `->get()` всего списка. */
    private const PER_PAGE = 50;

    public function index(Request $request, Post $post): JsonResponse
    {
        // Д3 пост-ревью: комментарии приватного или неактивного поста не отдаются
        // посторонним (политика — единственная точка правды по видимости).
        Gate::authorize('view', $post);

        $viewer = $request->user();
        $isStaff = $viewer !== null && $viewer->hasAnyRole(['moderator', 'admin']);

        $comments = $post->comments()
            ->with('user')
            // Спам виден только стаффу (С10 пост-ревью).
            ->when(! $isStaff, function (Builder $query): void {
                $query->where('is_spam', false);
            })
            ->orderBy('id')
            ->cursorPaginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($comments->items())
                ->map(fn (Comment $comment): array => (new CommentResource($comment))->resolve())
                ->all(),
            // ADR-0009: meta/links с курсором, а не «весь список».
            'meta' => [
                'per_page' => self::PER_PAGE,
                'next_cursor' => $comments->nextCursor()?->encode(),
                'has_more' => $comments->hasMorePages(),
            ],
            'links' => [
                'next' => $comments->nextPageUrl(),
            ],
        ]);
    }

    public function store(Request $request, Post $post, StoreCommentAction $action): JsonResponse
    {
        // Право на комментарий — то же, что в вебе (`CommentPolicy::create`).
        // Маршрут проверяет только ability токена `posts.write`; без гейта
        // токен давал бы комментарии пользователю без `comments.create`.
        Gate::authorize('create', Comment::class);

        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:5000']]);

        $comment = $action->execute($request->user(), (int) $post->getKey(), (string) $data['body'], $request->ip());

        return response()->json(['data' => (new CommentResource($comment))->resolve()], 201);
    }

    public function destroy(Comment $comment): JsonResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->json(null, 204);
    }
}
