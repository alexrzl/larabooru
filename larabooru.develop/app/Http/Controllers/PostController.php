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
use App\Http\Resources\JsonApi\CommentResource;
use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\PostDetailResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\PostTagHistoryResource;
use App\Http\Resources\JsonApi\TagResource;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\AppSetting;
use App\Models\Comment;
use App\Models\Note;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Search\PostSearchService;
use App\Services\Tags\RelatedTagsService;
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
        $tags = $this->tagList($filters['tags']);

        $query = ($tags === [] ? Post::query()->active()->listed() : $search->searchByTags($tags))
            ->guestSafe($request->user());

        // Быстрые фильтры главной: свежее / лучшее за неделю / за месяц.
        $query = $this->byPeriod($query, $filters['period']);

        // Фильтр по рейтингу (safe/questionable/explicit) — раньше не применялся.
        if ($filters['rating'] !== null) {
            $query->where('rating', $filters['rating']);
        }

        $paginator = $this->paginate($this->sorted($query, $filters['sort']));

        return Inertia::render('posts/Index', [
            'posts' => PaginationProps::wrap($paginator, PostResource::class),
            'filters' => $filters,
            'sidebarTags' => $this->sidebarTags($this->collectTags($paginator->getCollection()), $tags, $filters, false, $request->user()),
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

    public function show(string $post, Request $request, PostSearchService $search): Response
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

        $neighbors = $this->neighbors($post, $request, $search);

        // Спам видят только модераторы (CommentPolicy::view), а список отдаётся
        // массивом, поэтому фильтруем запрос, а не каждый ресурс.
        $comments = $post->comments()->with(['user', 'parent'])->oldest();

        if (! $request->user()?->can('comments.moderate')) {
            $comments->where('is_spam', false);
        }

        // `resolve()` — props без JSON:API-обёртки `data` (docs/props-contract.md 10.1).
        return Inertia::render('posts/Show', [
            'post' => (new PostDetailResource($post))->resolve(),
            // Переходы «предыдущий/следующий» в рамках текущего поиска (2026-11-27).
            'neighbors' => $neighbors,
            'searchLabel' => $this->searchLabel($post, $request),
            // На странице поста показываем статистику по всем постам (не по текущему).
            'sidebarTags' => $this->sidebarTags(array_map('strval', $post->tags_array ?? []), [], [], true, $request->user()),
            'comments' => CommentResource::collection($comments->get())->resolve(),
            'notes' => NoteResource::collection($post->notes()->where('is_active', true)->get())->resolve(),
            'relatedPosts' => PostResource::collection($this->relatedPosts($post))->resolve(),
            'tagHistory' => PostTagHistoryResource::collection($post->tagHistories)->resolve(),
            'can' => $this->abilities($post),
        ]);
    }

    /**
     * Соседние посты в рамках текущего поиска (теги, рейтинг, сортировка).
     *
     * «Предыдущий» — выше по списку, «следующий» — ниже. Если фильтров нет,
     * идём по всей ленте в порядке текущей сортировки.
     *
     * @return array{prev: array{ulid: string}|null, next: array{ulid: string}|null}
     */
    private function neighbors(Post $post, Request $request, PostSearchService $search): array
    {
        $tags = $this->tagList((string) $request->query('tags', ''));
        $rating = $request->query('rating');

        // Без явных фильтров пейджинг работает в рамках рейтинга самого поста.
        if ($tags === [] && ! is_string($rating)) {
            $rating = $post->rating;
        }
        $sort = (string) $request->query('sort', 'newest');
        $period = (string) $request->query('period', '');
        $period = in_array($period, ['week', 'month'], true) ? $period : null;

        $base = ($tags === [] ? Post::query()->active()->listed() : $search->searchByTags($tags))
            ->guestSafe($request->user());
        $base = $this->byPeriod($base, $period);

        if (is_string($rating) && $rating !== '') {
            $base->where('rating', $rating);
        }

        $column = $sort === 'score' ? 'score' : 'created_at';
        $value = $sort === 'score' ? (int) $post->score : (string) $post->created_at;

        $prev = (clone $base)
            ->whereRaw("($column, id) > (?, ?)", [$value, $post->getKey()])
            ->orderBy($column)
            ->orderBy('id')
            // `id` обязателен: ссылка строится через `getKey()` (канонический
            // адрес — числовой id, гибрид D-1). Без него получался `/posts/?…`.
            ->first(['id', 'ulid']);

        $next = (clone $base)
            ->whereRaw("($column, id) < (?, ?)", [$value, $post->getKey()])
            ->orderByDesc($column)
            ->orderByDesc('id')
            ->first(['id', 'ulid']);

        // Ссылки несут текущий поиск, иначе при листании контекст теряется.
        $query = $request->getQueryString();

        if ($query === null || $query === '') {
            $query = 'rating='.urlencode((string) $post->rating);
        }

        $suffix = '?'.$query;

        return [
            'prev' => $prev === null ? null : [
                'ulid' => (string) $prev->ulid,
                'url' => '/posts/'.$prev->getKey().$suffix,
            ],
            'next' => $next === null ? null : [
                'ulid' => (string) $next->ulid,
                'url' => '/posts/'.$next->getKey().$suffix,
            ],
        ];
    }

    /** Подпись текущего поиска для полосы переходов: «Поиск: safe» / «1girl solo». */
    private function searchLabel(Post $post, Request $request): string
    {
        $tags = trim((string) $request->query('tags', ''));
        $rating = $request->query('rating');

        // Прямая ссылка на пост: показываем поиск по его рейтингу.
        if ($tags === '' && ! is_string($rating)) {
            $rating = $post->rating;
        }

        $parts = [];

        if ($tags !== '') {
            $parts[] = $tags;
        }

        if (is_string($rating) && $rating !== '') {
            $parts[] = $rating;
        }

        return $parts === [] ? '' : __('common.search').': '.implode(' · ', $parts);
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
    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();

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

        return [
            'tags' => (string) $request->query('tags', ''),
            'rating' => in_array($request->query('rating'), ['safe', 'questionable', 'explicit'], true)
                ? (string) $request->query('rating')
                : null,
            'sort' => $sort,
            'period' => $period,
        ];
    }

    /**
     * Ограничение по дате для «Лучшее за неделю/месяц».
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    private function byPeriod(Builder $query, ?string $period): Builder
    {
        return match ($period) {
            'week' => $query->where('created_at', '>=', now()->subDays(7)),
            'month' => $query->where('created_at', '>=', now()->subDays(30)),
            default => $query,
        };
    }

    /**
     * @return list<string>
     */
    private function tagList(string $tags): array
    {
        $parsed = preg_split('/\s+/', trim(mb_strtolower($tags))) ?: [];

        return array_values(array_filter($parsed, static fn (string $tag): bool => $tag !== ''));
    }

    /**
     * Ссылки тега в сайдбаре: «только этот тег», «добавить», «исключить».
     *
     * Собираются на сервере: клиент не всегда видит свежие props сайдбара,
     * и склейка отбора на клиенте теряла предыдущие теги.
     *
     * Отрицательные теги приходят в отборе как `-tag` (см. `PostSearchService::parseTags`).
     *
     * @param  list<string>  $selected
     * @param  array{rating?: string|null, sort?: string, period?: string|null}  $filters
     * @return array{href: string, only_href: string, include_href: string, exclude_href: string, selected: bool, excluded: bool}
     */
    private function tagLink(string $name, array $selected, array $filters): array
    {
        $normalize = static function (string $value): string {
            return str_replace(' ', '_', ltrim(trim(mb_strtolower($value)), '+'));
        };

        $positive = [];
        $negative = [];

        foreach ($selected as $raw) {
            $value = $normalize((string) $raw);

            if ($value === '') {
                continue;
            }

            if (str_starts_with($value, '-')) {
                $negative[] = ltrim($value, '-');
            } elseif (! in_array($value, $positive, true)) {
                $positive[] = $value;
            }
        }

        $positive = array_values(array_unique($positive));
        $negative = array_values(array_unique($negative));

        $isSelected = in_array($name, $positive, true);
        $isExcluded = in_array($name, $negative, true);

        $url = function (array $positives, array $negatives) use ($filters): string {
            $tags = [
                ...$positives,
                ...array_map(static fn (string $tag): string => '-'.$tag, $negatives),
            ];

            $params = [];

            if ($tags !== []) {
                $params['tags'] = implode(' ', $tags);
            }

            if (! empty($filters['rating'])) {
                $params['rating'] = (string) $filters['rating'];
            }

            if (! empty($filters['sort']) && $filters['sort'] !== 'newest') {
                $params['sort'] = (string) $filters['sort'];
            }

            if (! empty($filters['period'])) {
                $params['period'] = (string) $filters['period'];
            }

            return '/posts'.($params === [] ? '' : '?'.http_build_query($params));
        };

        $without = static fn (array $values): array => array_values(array_filter(
            $values,
            static fn (string $value): bool => $value !== $name,
        ));

        return [
            // Клик по названию — только этот тег (остальные теги сбрасываются).
            'only_href' => $url([$name], []),
            // «+» — добавить к текущему набору (и убрать из исключённых).
            'include_href' => $url([...$without($positive), $name], $without($negative)),
            // «−» — исключить; повторный клик возвращает тег в набор.
            'exclude_href' => $isExcluded
                ? $url($positive, $without($negative))
                : $url($without($positive), [...$without($negative), $name]),
            // Совместимость с прежним поведением «переключить».
            'href' => $isSelected
                ? $url($without($positive), $negative)
                : $url([...$positive, $name], $without($negative)),
            'selected' => $isSelected,
            'excluded' => $isExcluded,
        ];
    }

    /**
     * Имена исключённых тегов из строки отбора (`alpha -beta` → `['beta']`).
     *
     * @param  list<string>  $selected
     * @return list<string>
     */
    private function excludedTagNames(array $selected): array
    {
        $names = [];

        foreach ($selected as $raw) {
            $value = str_replace(' ', '_', ltrim(trim(mb_strtolower((string) $raw)), '+'));

            if (str_starts_with($value, '-') && strlen($value) > 1) {
                $names[] = ltrim($value, '-');
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Теги постов страницы с частотой (для сайдбара) и «популярные за всё время».
     *
     * Порядок групп: copyright → character → artist → general → meta
     * (согласовано 2026-11-27). Второй блок включается настройкой
     * `sidebar_tags_popular` в админке.
     *
     * @param  list<string>  $names
     * @param  list<string>  $selectedTags
     * @param  array{rating?: string|null, sort?: string, period?: string|null}  $filters
     * @return SidebarTags
     */
    private function sidebarTags(array $names, array $selectedTags = [], array $filters = [], bool $globalCounts = false, ?User $user = null): array
    {
        $counts = array_count_values($names);

        $order = [
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_META,
        ];

        $byCategory = [];

        if ($counts !== []) {
            $tags = Tag::query()
                ->whereIn('name', array_keys($counts))
                ->where('is_disabled', false)
                // Для страницы поста — живой счётчик по всем постам.
                // Гостю считаем только `safe`-посты (готовый `safe_post_count`).
                ->when($globalCounts && $user !== null, static fn (Builder $builder): Builder => $builder->withCount('posts'))
                ->get(['name', 'slug', 'category', 'post_count', 'safe_post_count']);

            foreach ($tags as $tag) {
                $name = (string) $tag->name;

                $byCategory[(string) $tag->category][] = [
                    'name' => $name,
                    'slug' => (string) $tag->slug,
                    // $globalCounts — статистика по всем постам (страница поста), иначе частота на странице.
                    'count' => $globalCounts
                        ? (int) ($user === null ? $tag->safe_post_count : ($tag->posts_count ?? $tag->post_count))
                        : (int) ($counts[$name] ?? 0),
                    ...$this->tagLink($name, $selectedTags, $filters),
                ];
            }
        }

        // Исключённые теги по определению отсутствуют в выдаче, но остаются
        // в сайдбаре — иначе «−» было бы необратимым (согласовано 2026-11-27).
        foreach ($this->excludedTagNames($selectedTags) as $name) {
            if (isset($counts[$name])) {
                continue;
            }

            $tag = Tag::query()
                ->where('name', $name)
                ->where('is_disabled', false)
                ->first(['name', 'slug', 'category', 'post_count']);

            if ($tag === null) {
                continue;
            }

            $byCategory[(string) $tag->category][] = [
                'name' => (string) $tag->name,
                'slug' => (string) $tag->slug,
                'count' => (int) $tag->post_count,
                ...$this->tagLink((string) $tag->name, $selectedTags, $filters),
            ];
        }

        $groups = [];

        foreach ($order as $category) {
            $group = $byCategory[$category] ?? [];

            if ($group === []) {
                continue;
            }

            usort($group, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

            $groups[] = [
                'category' => $category,
                'label' => (string) __('common.tag_category.'.$category),
                'tags' => $group,
            ];
        }

        $showPopular = AppSetting::bool('sidebar_tags_popular', false);
        $popular = [];

        if ($showPopular) {
            /** @var list<SidebarTag> $popular */
            $popular = Tag::query()
                ->where('is_disabled', false)
                ->orderByDesc('post_count')
                ->orderBy('name')
                ->limit(30)
                ->get(['name', 'slug', 'post_count'])
                ->map(fn (Tag $tag): array => [
                    'name' => (string) $tag->name,
                    'slug' => (string) $tag->slug,
                    'count' => (int) $tag->post_count,
                    ...$this->tagLink((string) $tag->name, $selectedTags, $filters),
                ])
                ->all();
        }

        return ['page' => $groups, 'popular' => $popular, 'show_popular' => $showPopular];
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @return list<string>
     */
    private function collectTags(Collection $posts): array
    {
        $names = [];

        foreach ($posts as $post) {
            foreach (($post->tags_array ?? []) as $name) {
                $names[] = (string) $name;
            }
        }

        return $names;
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
        return $query->with('user')->paginate(self::PER_PAGE)->withQueryString();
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
