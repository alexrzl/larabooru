<?php

namespace App\Http\Controllers;

use App\Actions\Comments\StoreCommentAction;
use App\Http\Requests\StoreCommentRequest;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;

/**
 * Комментарии (TZ_AI.md Фаза 7.6): создание со страницы поста.
 *
 * Тело записи — заготовка `StoreCommentAction` (Фаза 6). Список комментариев
 * отдаёт `PostController::show` (props `comments`).
 */
final class CommentController extends Controller
{
    #[Authorize('create', Comment::class)]
    public function store(StoreCommentRequest $request, Post $post, StoreCommentAction $action): RedirectResponse
    {
        $action->execute($request->user(), (int) $post->getKey(), (string) $request->validated()['body']);

        return back()->with('success', __('common.comment_added'));
    }
}
