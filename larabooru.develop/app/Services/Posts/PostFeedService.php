<?php

namespace App\Services\Posts;

use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Search\PostSearchService;
use App\Services\Tags\RelatedTagsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Лента постов: фильтры, сортировка, пагинация и связанные теги (G6).
 *
 * Контроллер отдаёт сюда разобранные фильтры (`PostListFilters`) и получает
 * готовую страницу — без `whereRaw`, cookie и прочей логики в HTTP-слое.
 */
final class PostFeedService
{
    public const PER_PAGE = 40;

    public function __construct(
        private readonly PostSearchService $search,
        private readonly RelatedTagsService $relatedTags,
    ) {}

    /**
     * @param  array{tags: string, rating: string|null, sort: string, period: string|null}  $filters
     * @return array{tags: list<string>, posts: LengthAwarePaginator<int, Post>}
     */
    public function page(array $filters, ?User $user): array
    {
        $tags = $this->search->parseTagList($filters['tags']);

        $query = ($tags === [] ? Post::query()->active()->listed() : $this->search->searchByTags($tags))
            ->guestSafe($user);

        // Быстрые фильтры главной: свежее / лучшее за неделю / за месяц.
        $query = $this->search->byPeriod($query, $filters['period']);

        if ($filters['rating'] !== null) {
            $query->where('rating', $filters['rating']);
        }

        $paginator = $this->sorted($query, $filters['sort'])
            ->with('user')
            ->withCardRelations($user)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ['tags' => $tags, 'posts' => $paginator];
    }

    /**
     * Связанные теги для текущего фильтра — по первому тегу (кэш `RelatedTagsService`).
     *
     * @param  list<string>  $tags
     * @return Collection<int, Tag>
     */
    public function relatedTags(array $tags): Collection
    {
        $tag = $tags === [] ? null : Tag::query()->where('name', $tags[0])->first();

        if ($tag === null) {
            return new Collection;
        }

        $ids = array_column($this->relatedTags->related($tag), 'id');

        return Tag::query()->whereIn('id', $ids)->get();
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
}
