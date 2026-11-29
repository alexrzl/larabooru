<?php

namespace App\Http\Controllers;

use App\Actions\Artists\UpdateArtistAction;
use App\Http\Requests\StoreArtistRequest;
use App\Http\Requests\UpdateArtistRequest;
use App\Http\Resources\JsonApi\ArtistResource;
use App\Http\Resources\JsonApi\ArtistUrlResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Artist;
use App\Services\Search\PostSearchService;
use App\Support\Inertia\PaginationProps;
use App\Support\Postgres\StatementTimeout;
use App\Support\Search\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Страницы художников (TZ_AI.md Фаза 7.5, props — docs/props-contract.md).
 *
 * Посты художника — по одноимённому тегу категории `artist` (модель буру:
 * `artists` хранит реестр и ссылки, связь с постами — через теги).
 */
final class ArtistController extends Controller
{
    private const PER_PAGE = 40;

    private const POSTS_LIMIT = 24;

    public function index(Request $request): Response
    {
        $search = SearchTerm::clean($request->query('search', ''));

        $artists = Artist::query()
            ->when($search !== '', fn (Builder $builder): Builder => $builder->where('name', 'ilike', $search.'%'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('artists/Index', [
            'artists' => PaginationProps::wrap($artists, ArtistResource::class),
            'filters' => ['search' => $search],
            'can' => ['create' => (bool) $request->user()?->can('create', Artist::class)],
        ]);
    }

    #[Authorize('view', 'artist')]
    public function show(Request $request, Artist $artist, PostSearchService $search): Response
    {
        $artist->load(['urls', 'alias', 'group']);

        // С11/B24: лимит времени — только вокруг тегового поиска, а не на весь рендер.
        $query = $search->searchByTags([$artist->name])
            ->guestSafe($request->user())
            ->with('user')
            ->withCardRelations($request->user())
            ->orderByDesc('id')
            ->limit(self::POSTS_LIMIT);

        $posts = StatementTimeout::run(fn () => $query->get());

        return Inertia::render('artists/Show', [
            'artist' => (new ArtistResource($artist))->resolve(),
            'urls' => ArtistUrlResource::collection($artist->urls)->resolve(),
            'posts' => PostResource::collection($posts)->resolve(),
            'can' => ['edit' => (bool) request()->user()?->can('update', $artist)],
        ]);
    }

    /**
     * Формы создания и редактирования — модальные (согласовано 2026-11-26);
     * старые страницы редиректят в `?modal=…`, ссылки не ломаются.
     */
    #[Authorize('update', 'artist')]
    public function edit(Artist $artist): RedirectResponse
    {
        return redirect()->route('artists.show', ['artist' => $artist->ulid, 'modal' => 'edit']);
    }

    #[Authorize('update', 'artist')]
    public function update(UpdateArtistRequest $request, Artist $artist, UpdateArtistAction $action): RedirectResponse
    {
        $action->execute($request->user(), $artist, $request->validated());

        return redirect()->route('artists.show', $artist)->with('success', __('common.saved'));
    }

    #[Authorize('create', Artist::class)]
    public function create(): RedirectResponse
    {
        return redirect()->route('artists.index', ['modal' => 'create']);
    }

    #[Authorize('create', Artist::class)]
    public function store(StoreArtistRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $artist = Artist::query()->create([
            'name' => (string) $data['name'],
            'alias_id' => $data['alias_id'] ?? null,
            'group_id' => $data['group_id'] ?? null,
            'updater_id' => $request->user()?->getKey(),
        ]);

        // Ссылки: нормализация (`UrlNormalizerService`) — Фаза 6, пока пишем как есть.
        foreach ((array) ($data['urls'] ?? []) as $url) {
            $artist->urls()->create(['url' => (string) $url, 'normalized_url' => null]);
        }

        return redirect()->route('artists.show', $artist)->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'artist')]
    public function destroy(Artist $artist): RedirectResponse
    {
        $artist->delete();

        return redirect()->route('artists.index')->with('success', __('common.deleted'));
    }
}
