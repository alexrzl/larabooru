<?php

namespace App\Http\Controllers;

use App\Actions\Comments\StoreCommentAction;
use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Http\Resources\JsonApi\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Services\Comments\CommentThreads;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Комментарии (TZ_AI.md Фаза 7.6): создание со страницы поста и модерация.
 *
 * Тело создания — заготовка `StoreCommentAction` (Фаза 6). Модерация — списком:
 * `comments.moderate` (спам) и `comments.delete`.
 */
final class CommentController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        // Право модерации — до запроса (`CommentPolicy::moderate` требует экземпляр).
        abort_unless($request->user()->can('comments.moderate'), 403);

        $comments = Comment::query()
            ->with(['user', 'post'])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('comments/Index', [
            'comments' => PaginationProps::wrap($comments, CommentResource::class),
            'can' => ['moderate' => (bool) $request->user()?->can('comments.moderate')],
        ]);
    }

    /**
     * Следующая страница комментариев поста для кнопки «Показать ещё» (B1).
     *
     * Отдаётся JSON, а не Inertia-страница: список нужно **дописать** к уже
     * отрисованному, не теряя прокрутку и live-комментарии из WS.
     */
    public function page(Request $request, Post $post): JsonResponse
    {
        // Та же видимость, что у страницы поста (ADR-0020: 404, а не 403).
        abort_if(Gate::denies('view', $post), 404);

        return response()->json(
            app(CommentThreads::class)->page(
                $post,
                $request->user(),
                $request->query('cursor') === null ? null : (string) $request->query('cursor'),
            ),
        );
    }

    #[Authorize('create', Comment::class)]
    public function store(StoreCommentRequest $request, Post $post, StoreCommentAction $action): RedirectResponse
    {
        $action->execute(
            $request->user(),
            (int) $post->getKey(),
            (string) $request->validated()['body'],
            $request->ip(),
            isset($request->validated()['parent_ulid']) ? (string) $request->validated()['parent_ulid'] : null,
        );

        return back()->with('success', __('common.comment_added'));
    }

    #[Authorize('update', 'comment')]
    public function update(UpdateCommentRequest $request, Comment $comment): RedirectResponse
    {
        $comment->update([
            'body' => (string) $request->validated()['body'],
            'edited_at' => now(),
        ]);

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('moderate', 'comment')]
    public function moderate(Comment $comment): RedirectResponse
    {
        $comment->update(['is_spam' => ! $comment->is_spam]);

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'comment')]
    public function destroy(Comment $comment): RedirectResponse
    {
        $comment->delete();

        return back()->with('success', __('common.deleted'));
    }
}
