<?php

namespace App\Http\Controllers;

use App\Actions\Moderation\FlagPostAction;
use App\Actions\Posts\CreatePostAction;
use App\Actions\Posts\DeletePostAction;
use App\Actions\Posts\TransferPostChildrenAction;
use App\Actions\Posts\UpdatePostAction;
use App\Actions\Posts\VotePostAction;
use App\Http\Requests\DeletePostRequest;
use App\Http\Requests\SearchPostsRequest;
use App\Http\Requests\StoreFlagRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\TransferPostChildrenRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Requests\VotePostRequest;
use App\Models\Post;
use App\Services\Posts\PostIndexPageService;
use App\Services\Posts\PostPageService;
use App\Services\Posts\PostResolver;
use App\Support\Posts\PostUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Страницы постов (TZ_AI.md Фаза 7.3, props — docs/props-contract.md).
 *
 * Контроллер — только HTTP-адаптер (G6 ревью 2026-12-12, ADR-0027):
 * фильтры — `PostListFilters`, лента — `PostFeedService`, страница —
 * `PostPageService`, резолв адреса — `PostResolver`, запись — Actions.
 * Ни `whereRaw`, ни cookie-парсинга, ни `app()` здесь нет.
 *
 * @see docs/adr/0027-layer-boundaries.md
 */
final class PostController extends Controller
{
    public function index(
        SearchPostsRequest $request,
        PostIndexPageService $page,
    ): Response {
        return Inertia::render('posts/Index', $page->props($request));
    }

    public function show(
        string $post,
        Request $request,
        PostResolver $resolver,
        PostPageService $page,
    ): Response {
        $post = $resolver->resolve($post);

        abort_if($post === null, 404);

        // Решение владельца 2026-12-06: существующий пост, который политика не
        // пускает (private/pending/flagged/18+), отдаёт 403 — в том числе гостю.
        // 404 остаётся для несуществующих и неканонических числовых адресов (D-1).
        abort_if(Gate::denies('view', $post), 403);

        return Inertia::render('posts/Show', $page->props($post, $request));
    }

    /**
     * Форма загрузки — модалка на списке (согласовано 2026-11-26).
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('posts.index', ['modal' => 'create']);
    }

    #[Authorize('update', 'post')]
    public function edit(Post $post): RedirectResponse
    {
        return redirect()->to(PostUrl::path($post).'?modal=edit');
    }

    #[Authorize('update', 'post')]
    public function update(UpdatePostRequest $request, Post $post, UpdatePostAction $action): RedirectResponse
    {
        $action->execute($request->user(), $post, $request->validated());

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'post')]
    public function destroy(DeletePostRequest $request, Post $post, DeletePostAction $action): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $options = $request->options();

        $action->execute(
            $user,
            $post,
            $options['family_action'],
            $options['new_parent_ulid'],
            $options['pool_actions'],
        );

        return redirect()->route('posts.index')->with('success', __('common.deleted'));
    }

    #[Authorize('transferChildren', 'post')]
    public function transferChildren(
        TransferPostChildrenRequest $request,
        Post $post,
        TransferPostChildrenAction $action,
    ): RedirectResponse {
        $action->execute($post, (string) $request->validated()['new_parent_ulid']);

        return back()->with('success', __('posts.children_transferred'));
    }

    #[Authorize('vote', 'post')]
    public function vote(VotePostRequest $request, Post $post, VotePostAction $action): RedirectResponse
    {
        $action->execute($request->user(), $post, (int) $request->validated()['score']);

        return back();
    }

    #[Authorize('vote', 'post')]
    public function unvote(Request $request, Post $post, VotePostAction $action): RedirectResponse
    {
        $action->remove($request->user(), $post);

        return back();
    }

    #[Authorize('flag', 'post')]
    public function flag(StoreFlagRequest $request, Post $post, FlagPostAction $action): RedirectResponse
    {
        $action->execute($request->user(), $post, (string) $request->validated()['reason']);

        return back()->with('success', __('common.flag_sent'));
    }

    public function store(StorePostRequest $request, CreatePostAction $action): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $data = $request->validated();

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('validation.required', ['attribute' => 'file'])]);
        }

        // Единственная реализация загрузки — `CreatePostAction` (A1 ревью
        // 2026-12-12): веб и API больше не расходятся в дедупе, схеме
        // `unlisted→public` и определении видео.
        $post = $action->execute($user, $data, $file);

        // Во время обработки пост `unlisted`, поэтому редирект — по ULID
        // (числовой id непубличный пост не резолвит, см. PostUrl/D-1).
        return redirect()
            ->to(PostUrl::path($post))
            ->with('success', __('common.upload_queued'));
    }
}
