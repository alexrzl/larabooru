<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Moderation\FlagPostAction;
use App\Actions\Posts\CreatePostAction;
use App\Actions\Posts\TransferPostChildrenAction;
use App\Actions\Posts\UpdatePostAction;
use App\Actions\Posts\VotePostAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\SearchPostsRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\TransferPostChildrenRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Resources\JsonApi\PostDetailResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Post;
use App\Services\Posts\PostHierarchyService;
use App\Support\Postgres\StatementTimeout;
use App\Support\Postgres\TextArray;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Posts API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч B).
 *
 * Read + интеракции (голос/избранное/жалоба). Загрузка, правка и удаление —
 * следующий срез (нужен `CreatePostAction`). Ответы — JSON:API-атрибуты через
 * `JsonApiResource` (без обёртки `data`-документа, как и `/posts/search`).
 */
final class PostController extends Controller
{
    private const PER_PAGE = 40;

    private const MAX_PER_PAGE = 100;

    public function index(SearchPostsRequest $request): JsonResponse
    {
        // С11 пост-ревью: потолки тегов и длины строки — в SearchPostsRequest.
        // B24: предел времени — только вокруг самого поискового запроса и
        // снимается сразу после него, а не остаётся на соединении.
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        // Фильтр по тегам: `?tags=tag1 tag2` — пересечение с `tags_array`.
        // PDO не умеет биндить массив в `?::text[]` (получался литерал «Array»,
        // и фильтр молча отдавал пустой список) — передаём литерал PostgreSQL.
        $tags = $this->tagsArray((string) $request->query('tags', ''));

        // §3.6 ревью 2026-11-28: курсор по неуникальной `score` без tie-breaker
        // давал недетерминированный порядок и потерю/дубли постов между
        // страницами (ADR-0009 требует детерминизма). Второй ключ — `id`.
        $sort = (string) $request->query('sort', 'id');

        $query = Post::query()
            ->where('status', Post::STATUS_ACTIVE)
            ->where('visibility', Post::VISIBILITY_PUBLIC)
            ->guestSafe($request->user())
            ->when($request->query('rating') !== null, fn ($query) => $query->where('rating', (string) $request->query('rating')))
            ->when($tags !== [], fn ($query) => $query->whereRaw('tags_array && ?::text[]', [TextArray::literal($tags)]))
            ->withCardRelations($request->user())
            ->orderByDesc($sort === 'score' ? 'score' : 'id')
            ->when($sort === 'score', static fn ($query) => $query->orderByDesc('id'));

        $posts = StatementTimeout::run(fn () => $query->cursorPaginate($perPage, ['*'], 'cursor'));

        return response()->json([
            'data' => $posts->getCollection()->map(fn (Post $post): array => (new PostResource($post))->resolve())->all(),
            'meta' => [
                'per_page' => $posts->perPage(),
                'next_cursor' => $posts->nextCursor()?->encode(),
                'prev_cursor' => $posts->previousCursor()?->encode(),
            ],
        ]);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        abort_unless($post->status === Post::STATUS_ACTIVE && $post->visibility === Post::VISIBILITY_PUBLIC, 404);

        // Гость не видит посты с рейтингом кроме safe (согласовано 2026-11-28).
        abort_if($request->user() === null && $post->rating !== Post::RATING_SAFE, 404);

        return response()->json(['data' => (new PostDetailResource($post))->resolve()]);
    }

    public function vote(Request $request, Post $post, VotePostAction $action): JsonResponse
    {
        // С10 пост-ревью: в API не было ни одной проверки политики — токен с
        // `posts.write` голосовал за невидимый пост и накручивал ему счёт.
        Gate::authorize('vote', $post);

        $data = $request->validate(['score' => ['required', 'integer', 'in:1,-1']]);

        $action->execute($request->user(), $post, (int) $data['score']);

        return response()->json(['data' => ['score' => $post->refresh()->score]], 201);
    }

    public function unvote(Request $request, Post $post, VotePostAction $action): JsonResponse
    {
        Gate::authorize('vote', $post);

        $action->remove($request->user(), $post);

        return response()->json(['data' => ['score' => $post->refresh()->score]]);
    }

    public function favorite(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('favorite', $post);

        $post->favorites()->firstOrCreate(['user_id' => $request->user()->getKey()]);

        return response()->json(['data' => ['is_favorited' => true, 'favorites_count' => $post->refresh()->favorites_count]], 201);
    }

    public function unfavorite(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('favorite', $post);

        $post->favorites()->where('user_id', $request->user()->getKey())->delete();

        return response()->json(['data' => ['is_favorited' => false, 'favorites_count' => $post->refresh()->favorites_count]]);
    }

    public function flag(Request $request, Post $post, FlagPostAction $action): JsonResponse
    {
        Gate::authorize('flag', $post);

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        $action->execute($request->user(), $post, (string) $data['reason']);

        return response()->json(['message' => __('common.flag_sent')], 201);
    }

    public function store(StorePostRequest $request, CreatePostAction $action): JsonResponse
    {
        Gate::authorize('create', Post::class);

        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        // Д5 пост-ревью: API использует те же правила, что и веб-загрузка
        // (`max:`, `mimes:`, `ImageFileRule`/`VideoFileRule`) — раньше здесь было
        // только `required,file`, и через API на публично раздаваемый диск
        // попадал файл любого типа и размера.
        $data = $request->validated();

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('validation.required', ['attribute' => 'file'])]);
        }

        // Единственная реализация загрузки — `CreatePostAction` (A1 ревью
        // 2026-12-12): дедуп с `withTrashed`, схема `unlisted→public` и
        // определение видео теперь совпадают с вебом.
        $post = $action->execute($user, $data, $file);

        return response()->json(['data' => (new PostResource($post))->resolve()], 201);
    }

    public function update(UpdatePostRequest $request, Post $post, UpdatePostAction $action): JsonResponse
    {
        // Тот же FormRequest, что и в вебе: нормализация id/ULID, запрет
        // «сам себе»/циклов, `Gate::view` на родителя и `deleted_at`. Раньше
        // здесь было собственное `validate([...])` без этих гвардов, и API
        // могло испортить дерево в обход веба.
        $action->execute($request->user(), $post, $request->validated());

        return response()->json(['data' => (new PostDetailResource($post->refresh()))->resolve()]);
    }

    public function transferChildren(
        TransferPostChildrenRequest $request,
        Post $post,
        TransferPostChildrenAction $action,
    ): JsonResponse {
        // Волна 25: тот же staff-only перенос, что и в вебе.
        $action->execute($post, (string) $request->validated()['new_parent_ulid']);

        return response()->json(null, 204);
    }

    public function destroy(Post $post, PostHierarchyService $hierarchy): JsonResponse
    {
        Gate::authorize('delete', $post);

        // Те же шаги, тот же порядок блокировок и тот же повтор транзакции, что в
        // вебе (волна 11): заблокировать пост с родителем и детьми, отсоединить
        // детей, мягко удалить, пересчитать флаг у родителя. Перечитывание под
        // блокировкой делает повтор безопасным: после откатанной попытки исходная
        // модель считает себя удалённой.
        DB::transaction(function () use ($post, $hierarchy): void {
            $target = $hierarchy->lockForDeletion(
                (int) $post->getKey(),
                $post->parent_id === null ? null : (int) $post->parent_id,
            );

            if (! $target instanceof Post) {
                return;
            }

            $parentId = $target->parent_id === null ? null : (int) $target->parent_id;

            $hierarchy->detachChildren((int) $target->getKey());

            $target->delete();

            // Мягкое удаление ребёнка снимает `has_children` у родителя и в API-пути:
            // иначе флаг расходится с реальностью до ручного вмешательства.
            $hierarchy->refresh($parentId);
        }, 3);

        return response()->json(null, 204);
    }

    /**
     * @return list<string>
     */
    private function tagsArray(string $tags): array
    {
        $names = array_values(array_filter(array_map(
            static fn (string $tag): string => trim($tag),
            array_values(array_filter(
                (array) preg_split('/\s+/', $tags, -1, PREG_SPLIT_NO_EMPTY),
                static fn (mixed $tag): bool => is_string($tag),
            )),
        )));

        return $names;
    }
}
