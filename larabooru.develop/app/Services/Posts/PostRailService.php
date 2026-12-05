<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Support\Media\MediaUrl;
use App\Support\Posts\PostUrl;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Полоса пула и родственных постов на странице поста (волна 9).
 *
 * Собирает три вещи для `posts/Show` (docs/design/pools/SPEC.md §6):
 * - выбранный пул: окно ±12 вокруг текущего поста, позиция и всего (по видимым),
 *   соседи для стрелок ‹ ›;
 * - список доступных пулов поста — для чипов переключения;
 * - родство: родитель, дочерние посты, число «ещё вариантов» у родителя.
 *
 * Видимость — тот же скоуп `Post::visibleTo()`, что у страницы пула: гостю
 * остаются только `safe` + `active`, приватные посты — автору и стаффу,
 * `unlisted` в полосе видим (как и на странице пула, ADR-0020). Учти: `visibleTo`
 * требует `status = active` и для автора, поэтому свой неактивный пост полосы
 * не получит (стафф видит всё). Приватные пулы отсекаются `PoolPolicy::view`.
 *
 * @phpstan-type RailThumb array{id: int, ulid: string, url: string, preview_url: string|null, rating: string, is_current: bool}
 * @phpstan-type RailNeighbor array{id: int, ulid: string, url: string}
 * @phpstan-type RailPool array{ulid: string, name: string, position: int, total: int, posts: list<RailThumb>, prev: RailNeighbor|null, next: RailNeighbor|null}
 * @phpstan-type RailPools array{pool: RailPool|null, pools: list<array{ulid: string, name: string}>}
 * @phpstan-type RailKinship array{parent: RailThumb|null, children: list<RailThumb>, children_total: int, siblings_count: int}
 */
final class PostRailService
{
    /** Полуширина окна: ±12 постов вокруг текущего (всего до 25). */
    public const WINDOW = 12;

    /** Сколько дочерних постов показываем миниатюрами. */
    public const CHILDREN_LIMIT = 12;

    /**
     * Пул и список пулов поста.
     *
     * @return RailPools
     */
    public function pool(Post $post, Request $request): array
    {
        $pools = $this->visiblePools($post, $request->user());

        if ($pools === []) {
            return ['pool' => null, 'pools' => []];
        }

        $selected = $this->selectPool($pools, $request->query('pool'));
        $window = $this->window($selected, $post, $request->user());

        return [
            'pool' => $window === null ? null : $window + [
                'ulid' => (string) $selected->ulid,
                'name' => (string) $selected->name,
            ],
            'pools' => array_map(
                static fn (Pool $pool): array => [
                    'ulid' => (string) $pool->ulid,
                    'name' => (string) $pool->name,
                ],
                $pools,
            ),
        ];
    }

    /**
     * Родство поста: родитель, дочерние, число вариантов у родителя.
     *
     * `null` — только если у поста нет родителя и нет видимых дочерних постов.
     * Родитель/дети, которых зритель не видит, в props не попадают.
     *
     * @return RailKinship|null
     */
    public function kinship(Post $post, Request $request): ?array
    {
        $viewer = $request->user();
        $hasParent = $post->parent_id !== null;

        $childrenTotal = $post->has_children
            ? Post::query()
                ->where('parent_id', $post->getKey())
                ->visibleTo($viewer)
                ->count()
            : 0;

        if (! $hasParent && $childrenTotal === 0) {
            return null;
        }

        $parent = null;

        if ($hasParent) {
            $parentPost = Post::query()
                ->whereKey($post->parent_id)
                ->visibleTo($viewer)
                ->with('files')
                ->first();

            $parent = $parentPost instanceof Post ? $this->thumb($parentPost) : null;
        }

        $children = [];

        if ($childrenTotal > 0) {
            /** @var list<RailThumb> $collected */
            $collected = Post::query()
                ->where('parent_id', $post->getKey())
                ->visibleTo($viewer)
                ->with('files')
                ->orderBy('id')
                ->limit(self::CHILDREN_LIMIT)
                ->get()
                ->map(fn (Post $child): array => $this->thumb($child))
                ->values()
                ->all();

            $children = $collected;
        }

        // «Ещё N вариантов» — другие дети того же родителя (как siblings в Danbooru).
        $siblingsCount = 0;

        if ($hasParent) {
            $siblingsCount = Post::query()
                ->where('parent_id', $post->parent_id)
                ->whereKeyNot($post->getKey())
                ->visibleTo($viewer)
                ->count();
        }

        return [
            'parent' => $parent,
            'children' => $children,
            'children_total' => $childrenTotal,
            'siblings_count' => $siblingsCount,
        ];
    }

    /**
     * Доступные зрителю пулы поста (публичные + свои, стаффу — все).
     *
     * @return list<Pool>
     */
    private function visiblePools(Post $post, ?User $viewer): array
    {
        /** @var EloquentCollection<int, Pool> $pools */
        $pools = $post->pools()->orderBy('pools.id')->get();

        $gate = Gate::forUser($viewer);

        /** @var list<Pool> $visible */
        $visible = $pools
            ->filter(static fn (Pool $pool): bool => $gate->allows('view', $pool))
            ->values()
            ->all();

        return $visible;
    }

    /**
     * Выбранный пул: `?pool={ulid}`, если он среди доступных, иначе первый.
     *
     * @param  list<Pool>  $pools
     */
    private function selectPool(array $pools, mixed $requested): Pool
    {
        if (is_string($requested) && $requested !== '') {
            foreach ($pools as $pool) {
                if ((string) $pool->ulid === $requested) {
                    return $pool;
                }
            }
        }

        return $pools[0];
    }

    /**
     * Окно пула вокруг текущего поста.
     *
     * @return array{position: int, total: int, posts: list<RailThumb>, prev: RailNeighbor|null, next: RailNeighbor|null}|null
     */
    private function window(Pool $pool, Post $post, ?User $viewer): ?array
    {
        // Порядок пула: родитель первым (см. `Pool::posts()`), затем
        // `pool_post.sequence`; при дублях/нулях добиваем по pivot-id, чтобы
        // окно было детерминированным.
        /** @var list<int> $ids */
        $ids = $pool->posts()
            ->visibleTo($viewer)
            ->orderBy('pool_post.id')
            ->pluck('posts.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $index = array_search((int) $post->getKey(), $ids, true);

        // Пост не входит в видимый состав пула (стафф на скрытом посте и т.п.).
        if (! is_int($index)) {
            return null;
        }

        $start = max(0, $index - self::WINDOW);
        $slice = array_slice($ids, $start, self::WINDOW * 2 + 1);

        /** @var EloquentCollection<int, Post> $models */
        $models = Post::query()
            ->whereKey($slice)
            ->with('files')
            ->get()
            ->keyBy('id');

        $posts = [];

        foreach ($slice as $id) {
            $model = $models->get($id);

            if ($model instanceof Post) {
                $posts[] = $this->thumb($model, $id === (int) $post->getKey());
            }
        }

        return [
            'position' => $index + 1,
            'total' => count($ids),
            'posts' => $posts,
            'prev' => $this->neighborFrom($models, $ids[$index - 1] ?? null),
            'next' => $this->neighborFrom($models, $ids[$index + 1] ?? null),
        ];
    }

    /**
     * Сосед по позиции — из уже загруженного окна (соседи всегда в ±12).
     *
     * @param  EloquentCollection<int, Post>  $models
     * @return RailNeighbor|null
     */
    private function neighborFrom(EloquentCollection $models, ?int $id): ?array
    {
        $neighbor = $id === null ? null : $models->get($id);

        if (! $neighbor instanceof Post) {
            return null;
        }

        return [
            'id' => (int) $neighbor->getKey(),
            'ulid' => (string) $neighbor->ulid,
            'url' => PostUrl::path($neighbor),
        ];
    }

    /**
     * Миниатюра поста для полосы.
     *
     * @return RailThumb
     */
    private function thumb(Post $post, bool $current = false): array
    {
        return [
            'id' => (int) $post->getKey(),
            'ulid' => (string) $post->ulid,
            // Адрес по правилу D-1: публичный — числовой, остальные — ULID
            // (иначе миниатюра unlisted/private вела бы на 404).
            'url' => PostUrl::path($post),
            'preview_url' => MediaUrl::preview($post),
            'rating' => (string) $post->rating,
            'is_current' => $current,
        ];
    }
}
