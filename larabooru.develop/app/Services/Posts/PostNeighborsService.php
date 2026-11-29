<?php

namespace App\Services\Posts;

use App\Models\Post;
use App\Services\Search\PostSearchService;
use Illuminate\Http\Request;

/**
 * «Предыдущий/Следующий» на странице поста (4.5, вынесено из `PostController`).
 *
 * Соседи считаются в рамках **текущего отбора** (теги, рейтинг, период,
 * сортировка), а при прямом заходе — в рамках рейтинга самого поста. Ссылки
 * несут тот же query, иначе при листании контекст поиска теряется.
 *
 * Ссылки строятся по числовому id: соседи всегда `public`+`active`
 * (см. `active()`/`listed()` в базовом запросе), значит гибридный адрес D-1
 * для них — `id`. Если поменять это правило, здесь должен быть `PostUrl`.
 */
final class PostNeighborsService
{
    public function __construct(private readonly PostSearchService $search) {}

    /**
     * @return array{
     *     prev: array{ulid: string, url: string}|null,
     *     next: array{ulid: string, url: string}|null
     * }
     */
    public function neighbors(Post $post, Request $request): array
    {
        $tags = $this->search->parseTagList((string) $request->query('tags', ''));
        $rating = $request->query('rating');

        // Без явных фильтров пейджинг работает в рамках рейтинга самого поста.
        if ($tags === [] && ! is_string($rating)) {
            $rating = $post->rating;
        }

        $sort = (string) $request->query('sort', 'newest');
        $period = (string) $request->query('period', '');
        $period = in_array($period, ['week', 'month'], true) ? $period : null;

        $base = ($tags === [] ? Post::query()->active()->listed() : $this->search->searchByTags($tags))
            ->guestSafe($request->user());
        $base = $this->search->byPeriod($base, $period);

        if (is_string($rating) && $rating !== '') {
            $base->where('rating', $rating);
        }

        $column = $sort === 'score' ? 'score' : 'created_at';
        $value = $sort === 'score' ? (int) $post->score : (string) $post->created_at;

        $prev = (clone $base)
            ->whereRaw("($column, id) > (?, ?)", [$value, $post->getKey()])
            ->orderBy($column)
            ->orderBy('id')
            // `id` обязателен: ссылка строится через `getKey()`. Без него
            // получался `/posts/?…` (регресс 2026-11-29, см. PostInfoBlockTest).
            ->first(['id', 'ulid']);

        $next = (clone $base)
            ->whereRaw("($column, id) < (?, ?)", [$value, $post->getKey()])
            ->orderByDesc($column)
            ->orderByDesc('id')
            ->first(['id', 'ulid']);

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
    public function searchLabel(Post $post, Request $request): string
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
}
