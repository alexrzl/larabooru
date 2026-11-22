<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreForumTopicRequest;
use App\Http\Requests\UpdateForumTopicRequest;
use App\Http\Resources\JsonApi\ForumPostResource;
use App\Http\Resources\JsonApi\ForumTopicResource;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Темы форума (TZ_AI.md Фаза 7.7, props `Forum/Index` и `Forum/TopicShow`).
 *
 * Ответы — `ForumPostController`. Правка темы: автор меняет заголовок,
 * стафф дополнительно закрепляет/закрывает (право `forum.moderate`).
 */
final class ForumTopicController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): Response
    {
        $topics = ForumTopic::query()
            ->with('creator')
            ->orderByDesc('is_sticky')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('forum/Index', [
            'topics' => PaginationProps::wrap($topics, ForumTopicResource::class),
            'can' => ['create' => (bool) $request->user()?->can('create', ForumTopic::class)],
        ]);
    }

    #[Authorize('view', 'topic')]
    public function show(ForumTopic $topic): Response
    {
        $topic->load('creator');

        $posts = $topic->posts()->with('creator')->orderBy('created_at')->orderBy('id')->get();

        $user = request()->user();

        return Inertia::render('forum/Show', [
            'topic' => (new ForumTopicResource($topic))->resolve(),
            'posts' => ForumPostResource::collection($posts)->resolve(),
            'can' => [
                'reply' => ! $topic->is_locked && $user !== null && $user->can('create', ForumTopic::class),
                'lock' => (bool) $user?->can('lock', $topic),
                'sticky' => (bool) $user?->can('moderate', $topic),
                'moderate' => (bool) $user?->can('moderate', $topic),
                'update' => (bool) $user?->can('update', $topic),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('forum/Create');
    }

    #[Authorize('create', ForumTopic::class)]
    public function store(StoreForumTopicRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $topic = ForumTopic::query()->create([
            'title' => (string) $data['title'],
            'creator_id' => $request->user()?->getKey(),
            // Закрепление при создании — только модерация.
            'is_sticky' => (bool) ($data['is_sticky'] ?? false)
                && $request->user()?->can('forum.moderate') === true,
        ]);

        // Первое сообщение темы — отдельная строка `forum_posts` (в `forum_topics` тела нет).
        ForumPost::query()->create([
            'topic_id' => $topic->getKey(),
            'creator_id' => $request->user()?->getKey(),
            'body' => (string) $data['body'],
        ]);

        $topic->update(['response_count' => 1]);

        return redirect()->route('forum.show', $topic)->with('success', __('common.saved'));
    }

    #[Authorize('update', 'topic')]
    public function edit(ForumTopic $topic): Response
    {
        $topic->load('creator');

        return Inertia::render('forum/Edit', [
            'topic' => (new ForumTopicResource($topic))->resolve(),
            'can' => [
                'update' => (bool) request()->user()?->can('update', $topic),
                'moderate' => (bool) request()->user()?->can('moderate', $topic),
            ],
        ]);
    }

    #[Authorize('update', 'topic')]
    public function update(UpdateForumTopicRequest $request, ForumTopic $topic): RedirectResponse
    {
        $data = $request->validated();

        // Закрепление и закрытие — только модерация (`forum.moderate`).
        if (! $request->user()?->can('moderate', $topic)) {
            unset($data['is_sticky'], $data['is_locked']);
        }

        $topic->update($data);

        return redirect()->route('forum.show', $topic)->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'topic')]
    public function destroy(ForumTopic $topic): RedirectResponse
    {
        // Ответы удаляются вместе с темой (FK `forum_posts.topic_id`), но явно —
        // чтобы не зависеть от onDelete у миграции.
        $topic->posts()->delete();
        $topic->delete();

        return redirect()->route('forum.index')->with('success', __('common.deleted'));
    }
}
