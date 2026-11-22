<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Comments\StoreCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\CommentResource;
use App\Models\Comment;
use App\Models\Post;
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
    public function index(Post $post): JsonResponse
    {
        $comments = $post->comments()
            ->with('user')
            ->oldest()
            ->get();

        return response()->json([
            'data' => $comments
                ->map(fn (Comment $comment): array => (new CommentResource($comment))->resolve())
                ->all(),
        ]);
    }

    public function store(Request $request, Post $post, StoreCommentAction $action): JsonResponse
    {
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
