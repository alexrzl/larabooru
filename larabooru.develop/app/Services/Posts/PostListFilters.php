<?php

namespace App\Services\Posts;

use Illuminate\Http\Request;

/**
 * Фильтры ленты постов из URL и cookie (G6 ревью 2026-12-12).
 *
 * Вынесено из `PostController`: контроллер остаётся HTTP-адаптером, а правила
 * «явный URL перекрывает cookie», белые списки рейтинга/периода/сортировки и
 * «гостю cookie не читаем» живут в одном месте и тестируются отдельно.
 *
 * @phpstan-type Filters array{tags: string, rating: string|null, sort: string, period: string|null}
 */
final class PostListFilters
{
    /**
     * @return Filters
     */
    public function fromRequest(Request $request): array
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
}
