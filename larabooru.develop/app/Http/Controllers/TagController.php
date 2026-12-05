<?php

namespace App\Http\Controllers;

use App\Actions\Tags\RenameTagAction;
use App\Http\Requests\UpdateTagRequest;
use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\TagAliasResource;
use App\Http\Resources\JsonApi\TagImplicationResource;
use App\Http\Resources\JsonApi\TagResource;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Services\Search\PostSearchService;
use App\Services\Tags\RelatedTagsService;
use App\Services\Tags\TagHistoryService;
use App\Support\Inertia\PaginationProps;
use App\Support\Postgres\StatementTimeout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Страницы тегов (TZ_AI.md Фаза 7.4, props — docs/props-contract.md).
 *
 * Категории — константы `Tag`; сортировка — `name`/`post_count` (контракт
 * `Tags/Index`). Переименование — заготовка `RenameTagAction` (Фаза 6).
 */
final class TagController extends Controller
{
    private const PER_PAGE = 60;

    private const POSTS_LIMIT = 24;

    public function index(Request $request): Response
    {
        $canManage = (bool) $request->user()?->can('tags.manage');

        // Вид удалённых — только стаффу: мягко удалённый тег нельзя выбрать
        // иначе, а массовое «восстановить» должно быть достижимо (волна 15).
        $trashed = $canManage && $request->boolean('trashed');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'category' => $request->query('category'),
            'sort' => (string) $request->query('sort', 'name'),
            'trashed' => $trashed,
        ];

        $query = Tag::query()
            ->when($trashed, fn (Builder $builder): Builder => $builder->onlyTrashed())
            // Отключённые теги видит только модератор/админ — иначе они
            // скрыты из списка (согласовано 2026-11-27).
            ->when(! $canManage, fn (Builder $builder): Builder => $builder->where('is_disabled', false))
            ->when($filters['search'] !== '', fn (Builder $builder): Builder => $builder->search($filters['search'], $filters['category']))
            ->when(
                $filters['search'] === '' && $filters['category'] !== null,
                fn (Builder $builder): Builder => $builder->byCategory((string) $filters['category']),
            );

        $query = $filters['sort'] === 'post_count'
            ? $query->orderByDesc('post_count')->orderBy('name')
            : $query->orderBy('name');

        return Inertia::render('tags/Index', [
            'tags' => PaginationProps::wrap($query->paginate(self::PER_PAGE)->withQueryString(), TagResource::class),
            'categories' => $this->categories(),
            'filters' => $filters,
            'can' => [
                'manage_tags' => (bool) $request->user()?->can('create', Tag::class),
                'manage_colors' => (bool) $request->user()?->hasRole('admin'),
                'manage_history' => $canManage,
            ],
        ]);
    }

    #[Authorize('view', 'tag')]
    public function show(Request $request, Tag $tag, PostSearchService $search, RelatedTagsService $related): Response
    {
        // С11/B24: лимит времени — только вокруг тегового поиска, а не на весь рендер.
        $query = $search->searchByTags([$tag->name])
            ->guestSafe($request->user())
            ->with('user')
            ->withCardRelations($request->user())
            ->orderByDesc('id')
            ->limit(self::POSTS_LIMIT);

        $posts = StatementTimeout::run(fn () => $query->get());

        return Inertia::render('tags/Show', [
            'tag' => (new TagResource($tag))->resolve(),
            'categories' => $this->categories(),
            'posts' => PostResource::collection($posts)->resolve(),
            'aliases' => TagAliasResource::collection(
                TagAlias::query()->where('alias_id', $tag->id)->with('alias')->get(),
            )->resolve(),
            'implications' => TagImplicationResource::collection(
                TagImplication::query()
                    ->where('predicate_id', $tag->id)
                    ->orWhere('consequent_id', $tag->id)
                    ->with(['predicate', 'consequent'])
                    ->get(),
            )->resolve(),
            'relatedTags' => $this->related($related, $tag),
            'can' => [
                'edit' => (bool) $request->user()?->can('update', $tag),
                'manage_tags' => (bool) $request->user()?->can('create', Tag::class),
            ],
        ]);
    }

    #[Authorize('update', 'tag')]
    /**
     * Форма редактирования тега — модалка на странице тега (согласовано 2026-11-26).
     */
    public function edit(Tag $tag): RedirectResponse
    {
        return redirect()->route('tags.show', ['tag' => $tag->slug, 'modal' => 'edit']);
    }

    #[Authorize('update', 'tag')]
    public function update(UpdateTagRequest $request, Tag $tag, RenameTagAction $action): RedirectResponse
    {
        $before = [
            'name' => $tag->name,
            'category' => $tag->category,
            'is_ambiguous' => (bool) $tag->is_ambiguous,
            'is_protected' => (bool) $tag->is_protected,
        ];

        $action->execute($request->user(), $tag, $request->validated());

        $data = $request->validated();

        // Категория и «неоднозначность» правятся здесь же; историю пишем одним
        // дифом, переименование добавляется в него же.
        $attributes = array_filter([
            'category' => $data['category'] ?? null,
            'is_ambiguous' => array_key_exists('is_ambiguous', $data) ? (bool) $data['is_ambiguous'] : null,
            'is_protected' => array_key_exists('is_protected', $data) ? (bool) $data['is_protected'] : null,
        ], static fn (mixed $value): bool => $value !== null);

        if ($attributes !== []) {
            $tag->update($attributes);
        }

        $changes = app(TagHistoryService::class)->diff($before, [
            'name' => $tag->name,
            'category' => $tag->category,
            'is_ambiguous' => (bool) $tag->is_ambiguous,
            'is_protected' => (bool) $tag->is_protected,
        ]);

        if ($changes !== []) {
            app(TagHistoryService::class)->record($tag, $request->user(), 'update', $changes);
        }

        $tag->refresh();

        // Со списка тегов пользователь должен остаться в списке: модалка там
        // открывается на месте, а не через `/tags/{slug}/edit`. Со страницы тега
        // (`?modal=edit`) возвращаемся на неё же, без параметров модалки.
        $previous = url()->previous();
        $path = (string) parse_url($previous, PHP_URL_PATH);
        $query = (string) parse_url($previous, PHP_URL_QUERY);
        parse_str($query, $params);
        unset($params['modal'], $params['id']);

        $target = $path === '/tags'
            ? $path.($params !== [] ? '?'.http_build_query($params) : '')
            : null;

        return ($target !== null
            ? redirect()->to($target)
            : redirect()->route('tags.show', $tag))
            ->with('success', __('common.saved'));
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function categories(): array
    {
        return array_map(static fn (string $category): array => [
            'value' => $category,
            'label' => __('common.tag_category.'.$category),
        ], [
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_META,
        ]);
    }

    /**
     * @return AnonymousResourceCollection<int, TagResource>
     */
    private function related(RelatedTagsService $related, Tag $tag): AnonymousResourceCollection
    {
        $ids = array_column($related->related($tag), 'id');

        return TagResource::collection(Tag::query()->whereIn('id', $ids)->get());
    }
}
