<?php

namespace App\Http\Controllers;

use App\Actions\Moderation\FlagPostAction;
use App\Actions\Posts\UpdatePostAction;
use App\Actions\Posts\VotePostAction;
use App\Http\Requests\SearchPostsRequest;
use App\Http\Requests\StoreFlagRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Requests\VotePostRequest;
use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\PostDetailResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\PostTagHistoryResource;
use App\Http\Resources\JsonApi\TagResource;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Comment;
use App\Models\Note;
use App\Models\Post;
use App\Models\Tag;
use App\Services\Comments\CommentThreads;
use App\Services\Posts\PostHierarchyService;
use App\Services\Posts\PostNeighborsService;
use App\Services\Posts\PostRailService;
use App\Services\Search\PostSearchService;
use App\Services\Tags\RelatedTagsService;
use App\Services\Tags\SidebarTagsBuilder;
use App\Support\Inertia\PaginationProps;
use App\Support\Media\MediaSettings;
use App\Support\Media\MediaType;
use App\Support\Posts\PostUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Страницы постов (TZ_AI.md Фаза 7.3, props — docs/props-contract.md).
 *
 * Контроллер тонкий (TZ_AI.md 0.4): чтение — Eloquent-скоупы и готовые сервисы
 * (`PostSearchService`, `RelatedTagsService`), запись — заготовки Actions
 * (`// TODO`, Фаза 6). Авторизация — атрибутом `#[Authorize]` и Policies Фазы 2.
 *
 * @phpstan-type SidebarTag array{name: string, slug: string, count: int, href: string, only_href: string, include_href: string, exclude_href: string, selected: bool, excluded: bool}
 * @phpstan-type SidebarTagGroup array{category: string, label: string, tags: list<SidebarTag>}
 * @phpstan-type SidebarTags array{page: list<SidebarTagGroup>, popular: list<SidebarTag>, show_popular: bool}
 */
final class PostController extends Controller
{
    private const PER_PAGE = 40;

    private const RELATED_LIMIT = 12;

    public function index(SearchPostsRequest $request, PostSearchService $search, RelatedTagsService $related): Response
    {
        $filters = $this->filters($request);
        $tags = $search->parseTagList($filters['tags']);

        $query = ($tags === [] ? Post::query()->active()->listed() : $search->searchByTags($tags))
            ->guestSafe($request->user());

        // Быстрые фильтры главной: свежее / лучшее за неделю / за месяц.
        $query = $search->byPeriod($query, $filters['period']);

        // Фильтр по рейтингу (safe/questionable/explicit) — раньше не применялся.
        if ($filters['rating'] !== null) {
            $query->where('rating', $filters['rating']);
        }

        $paginator = $this->paginate($this->sorted($query, $filters['sort']));

        // Сайдбар: теги постов текущей страницы (4.5 — вынесено в сервис).
        $sidebar = app(SidebarTagsBuilder::class);

        return Inertia::render('posts/Index', [
            'posts' => PaginationProps::wrap($paginator, PostResource::class),
            'filters' => $filters,
            'sidebarTags' => [
                'page' => $sidebar->page(
                    $sidebar->namesFromPosts($paginator->getCollection()),
                    $tags,
                    false,
                    $request->user(),
                ),
            ],
            'relatedTags' => $this->relatedTags($related, $tags),
            'can' => ['create_post' => (bool) $request->user()?->can('create', Post::class)],
            'limits' => [
                'image' => MediaSettings::imageLimit(),
                'video' => MediaSettings::videoLimit(),
            ],
            'extensions' => [
                'image' => (array) config('media.allowed.image_extensions', []),
                'video' => (array) config('media.allowed.video_extensions', []),
            ],
        ]);
    }

    public function show(string $post, Request $request, PostSearchService $search, PostNeighborsService $neighborsService, PostRailService $rail): Response
    {
        // Гибридный адрес (решение D-1): числовой id резолвит только публичный
        // активный пост, ULID — любой (дальше решает политика). Числовой id
        // непубличного поста отдаёт 404 и не раскрывает факт существования.
        $post = ctype_digit($post)
            ? Post::query()->listed()->active()->whereKey((int) $post)->first()
            : Post::query()->where('ulid', $post)->first();

        abort_if($post === null, 404);

        // ADR-0020: невидимый пост не должен раскрывать факт своего существования,
        // поэтому 404, а не 403 (403 отвечал бы «пост есть, но вам нельзя»).
        abort_if(Gate::denies('view', $post), 404);

        // user.profile нужен для аватара автора в блоке информации.
        $post->load(['user.profile', 'files', 'tagHistories.user']);

        // B1: первые 50 комментариев (корни + их ответы), остальное — по курсору
        // через `GET /posts/{post}/comments?cursor=…` (кнопка «Показать ещё»).
        $comments = app(CommentThreads::class)->page($post, $request->user());

        // Волна 9: полоса пула (±12 вокруг поста) и родство (родитель/дети).
        $railPool = $rail->pool($post, $request);

        // `resolve()` — props без JSON:API-обёртки `data` (docs/props-contract.md 10.1).
        return Inertia::render('posts/Show', [
            'post' => (new PostDetailResource($post))->resolve(),
            // Переходы «предыдущий/следующий» в рамках текущего поиска (4.5 — сервис).
            'neighbors' => $neighborsService->neighbors($post, $request),
            'searchLabel' => $neighborsService->searchLabel($post, $request),
            // Полоса пула и родственные посты (docs/design/pools/SPEC.md §6).
            'pool' => $railPool['pool'],
            'pools' => $railPool['pools'],
            'kinship' => $rail->kinship($post, $request),
            // На странице поста показываем статистику по всем постам (не по текущему).
            'sidebarTags' => [
                'page' => app(SidebarTagsBuilder::class)->page(
                    array_map('strval', $post->tags_array ?? []),
                    [],
                    true,
                    $request->user(),
                ),
            ],
            'comments' => $comments['data'],
            'commentsMeta' => $comments['meta'],
            'notes' => NoteResource::collection($post->notes()->where('is_active', true)->get())->resolve(),
            'relatedPosts' => PostResource::collection($this->relatedPosts($post))->resolve(),
            'tagHistory' => PostTagHistoryResource::collection($post->tagHistories)->resolve(),
            'can' => $this->abilities($post),
        ]);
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
    public function destroy(Post $post, PostHierarchyService $hierarchy): RedirectResponse
    {
        // Удаление в одной транзакции (волна 11): пост, его родитель и дети
        // блокируются одним запросом в порядке id (`lockForDeletion`), затем
        // дети отсоединяются, затем идёт мягкое удаление. Иначе встречное
        // удаление родителя и ребёнка даёт AB-BA deadlock.
        //
        // `attempts = 3` — повтор при остаточном deadlock (встречная правка
        // `parent_id` лочит строки в другом порядке). `parent_id` читается из уже
        // заблокированной строки: снимок до блокировки дал бы `refresh()` не тому
        // родителю, если ребёнка успели перенести.
        DB::transaction(function () use ($post, $hierarchy): void {
            $target = $hierarchy->lockForDeletion(
                (int) $post->getKey(),
                $post->parent_id === null ? null : (int) $post->parent_id,
            );

            // Пост удалили, пока запрос шёл до нас: работа уже сделана.
            if (! $target instanceof Post) {
                return;
            }

            $parentId = $target->parent_id === null ? null : (int) $target->parent_id;

            // Дети удаляемого поста становятся самостоятельными: ссылка на
            // невидимого родителя оставила бы живой `siblings_count` без родителя.
            $hierarchy->detachChildren((int) $target->getKey());

            $target->delete();

            // Мягкое удаление ребёнка снимает `has_children` у родителя (волна 10).
            $hierarchy->refresh($parentId);
        }, 3);

        return redirect()->route('posts.index')->with('success', __('common.deleted'));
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

    public function store(StorePostRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('validation.required', ['attribute' => 'file'])]);
        }

        $extension = MediaType::extensionFor($file);
        $isVideo = in_array($extension, MediaSettings::videoFormats(), true);

        $md5 = (string) md5_file((string) $file->getRealPath());

        // Уникальный индекс `posts.md5` держится и для мягко удалённых постов,
        // поэтому проверяем и их: иначе повторная загрузка ранее удалённого
        // файла пройдёт проверку и упадёт 500 на индексе.
        if (Post::query()->withTrashed()->where('md5', $md5)->exists()) {
            throw ValidationException::withMessages([
                'file' => __('common.upload_duplicate'),
            ]);
        }

        // Во время обработки публичный пост прячем в `unlisted`, а после
        // успешной обработки job вернёт ему `public` (согласовано 2026-11-27).
        $requestedVisibility = (string) ($data['visibility'] ?? Post::VISIBILITY_PUBLIC);
        $isProcessingPublic = $requestedVisibility === Post::VISIBILITY_PUBLIC;

        try {
            $post = Post::query()->create([
                'user_id' => $request->user()?->getKey(),
                'md5' => $md5,
                'file_ext' => $extension,
                'file_size' => (int) $file->getSize(),
                'width' => 0,
                'height' => 0,
                'rating' => $data['rating'] ?? Post::RATING_SAFE,
                'visibility' => $isProcessingPublic ? Post::VISIBILITY_UNLISTED : $requestedVisibility,
                'status' => Post::STATUS_PENDING,
                'source' => $data['source'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Гонка: проверка `exists()` не атомарна, а `posts.md5` — уникальный
            // индекс. Два параллельных аплоада одного файла не должны давать 500.
            throw ValidationException::withMessages([
                'file' => __('common.upload_duplicate'),
            ]);
        }

        $tempPath = 'tmp/'.Str::uuid().'.'.$extension;
        $file->storeAs('tmp', basename($tempPath), ['disk' => (string) config('media.disk', 'media')]);

        $tags = $this->parseTags($data['tags'] ?? null);
        $restoreVisibility = $isProcessingPublic ? Post::VISIBILITY_PUBLIC : null;

        if ($isVideo) {
            ProcessUploadedVideoJob::dispatch($post->id, $tempPath, $tags, null, $restoreVisibility);
        } else {
            ProcessUploadedPostJob::dispatch($post->id, $tempPath, $tags, null, $restoreVisibility);
        }

        // Во время обработки пост `unlisted`, поэтому редирект — по ULID
        // (числовой id непубличный пост не резолвит, см. PostUrl/D-1).
        return redirect()
            ->to(PostUrl::path($post))
            ->with('success', __('common.upload_queued'));
    }

    /**
     * Фильтры списка. Если `period`/`sort` не переданы в URL, берём выбор из
     * cookie `posts_quick` (`fresh` | `week` | `month`) — так последний быстрый
     * фильтр запоминается и для гостя, и для авторизованного (согласовано 2026-11-27).
     * Рейтинг запоминается так же, в cookie `posts_rating` (2026-12-02): пустое
     * значение `rating` в URL («Любой») — это явный сброс, cookie не применяется.
     * Гостю cookie не читаем: он видит только `safe` (`guestSafe`).
     *
     * @return array{tags: string, rating: string|null, sort: string, period: string|null}
     */
    private function filters(Request $request): array
    {
        $quickCookie = $request->cookie('posts_quick', '');
        // Cookie должна быть строкой: массив (подделка или старый формат) игнорируем.
        $quick = is_string($quickCookie) ? $quickCookie : '';
        $period = (string) $request->query('period', '');

        if ($period === '' && $request->query('sort') === null) {
            $period = in_array($quick, ['week', 'month'], true) ? $quick : '';
        }

        $period = in_array($period, ['week', 'month'], true) ? $period : null;

        $sort = (string) $request->query('sort', '');

        if ($sort === '') {
            $sort = $period === null ? 'newest' : 'score';
        }

        // Рейтинг: приоритет у явного параметра в URL (даже пустого), иначе —
        // сохранённый выбор из cookie. Гостю cookie не применяем: он и так видит
        // только `safe` (`guestSafe`), а сохранённый `explicit` дал бы пустой
        // список, который нечем сбросить (ревью 8.2, 2026-12-02).
        $rating = (string) $request->query('rating', '');

        if ($request->user() !== null && ! $request->query->has('rating')) {
            $ratingCookie = $request->cookie('posts_rating', '');
            $rating = is_string($ratingCookie) ? $ratingCookie : '';
        }

        return [
            'tags' => (string) $request->query('tags', ''),
            'rating' => in_array($rating, ['safe', 'questionable', 'explicit'], true)
                ? $rating
                : null,
            'sort' => $sort,
            'period' => $period,
        ];
    }

    /**
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    private function sorted(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'score' => $query->orderByDesc('score')->orderByDesc('id'),
            'favorites' => $query->orderByDesc('favorites_count')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    /**
     * @param  Builder<Post>  $query
     * @return LengthAwarePaginator<int, Post>
     */
    private function paginate(Builder $query): LengthAwarePaginator
    {
        return $query->with('user')->withCardRelations(request()->user())->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Связанные теги для текущего фильтра — по первому тегу (кэш `RelatedTagsService`).
     *
     * @param  list<string>  $tags
     * @return AnonymousResourceCollection<int, TagResource>
     */
    private function relatedTags(RelatedTagsService $related, array $tags): mixed
    {
        $tag = $tags === [] ? null : Tag::query()->where('name', $tags[0])->first();

        if ($tag === null) {
            return TagResource::collection(collect());
        }

        $ids = array_column($related->related($tag), 'id');

        return TagResource::collection(Tag::query()->whereIn('id', $ids)->get());
    }

    /**
     * Связанные посты — по первым трём тегам через тот же поиск, что и API.
     *
     * @return Collection<int, Post>
     */
    private function relatedPosts(Post $post): Collection
    {
        $tags = array_slice($post->tags_array ?? [], 0, 3);

        if ($tags === []) {
            return new Collection;
        }

        return app(PostSearchService::class)
            ->searchByTags($tags)
            ->guestSafe(request()->user())
            ->withCardRelations(request()->user())
            ->whereKeyNot($post->getKey())
            ->limit(self::RELATED_LIMIT)
            ->get();
    }

    /**
     * @return array<string, bool>
     */
    private function abilities(Post $post): array
    {
        $user = request()->user();

        return [
            'edit' => (bool) $user?->can('update', $post),
            'delete' => (bool) $user?->can('delete', $post),
            'vote' => (bool) $user?->can('vote', $post),
            'favorite' => (bool) $user?->can('favorite', $post),
            'flag' => (bool) $user?->can('flag', $post),
            'comment' => (bool) $user?->can('create', Comment::class),
            'add_note' => (bool) $user?->can('create', Note::class),
        ];
    }

    /**
     * @return list<string>
     */
    private function parseTags(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $tags = preg_split('/\s+/', trim(mb_strtolower($raw))) ?: [];

        return array_values(array_unique(array_map(
            static fn (string $tag): string => str_replace(' ', '_', trim($tag)),
            array_filter($tags, static fn (string $tag): bool => $tag !== ''),
        )));
    }
}
