<?php

namespace App\Http\Controllers;

use App\Actions\Artists\UpdateArtistAction;
use App\Http\Requests\UpdateArtistRequest;
use App\Http\Resources\JsonApi\ArtistResource;
use App\Http\Resources\JsonApi\ArtistUrlResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Artist;
use App\Services\Search\PostSearchService;
use App\Support\Inertia\PaginationProps;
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
        $search = str_replace(['%', '_'], '', trim((string) $request->query('search', '')));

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
    public function show(Artist $artist, PostSearchService $search): Response
    {
        $artist->load(['urls', 'alias', 'group']);

        $posts = $search->searchByTags([$artist->name])
            ->with('user')
            ->orderByDesc('id')
            ->limit(self::POSTS_LIMIT)
            ->get();

        return Inertia::render('artists/Show', [
            'artist' => (new ArtistResource($artist))->resolve(),
            'urls' => ArtistUrlResource::collection($artist->urls)->resolve(),
            'posts' => PostResource::collection($posts)->resolve(),
            'can' => ['edit' => (bool) request()->user()?->can('update', $artist)],
        ]);
    }

    #[Authorize('update', 'artist')]
    public function edit(Artist $artist): Response
    {
        $artist->load(['urls', 'alias', 'group']);

        return Inertia::render('artists/Edit', [
            'artist' => (new ArtistResource($artist))->resolve(),
            'urls' => ArtistUrlResource::collection($artist->urls)->resolve(),
            'can' => ['edit' => (bool) request()->user()?->can('update', $artist)],
        ]);
    }

    #[Authorize('update', 'artist')]
    public function update(UpdateArtistRequest $request, Artist $artist, UpdateArtistAction $action): RedirectResponse
    {
        $action->execute($request->user(), $artist, $request->validated());

        return redirect()->route('artists.show', $artist)->with('success', __('common.saved'));
    }
}
