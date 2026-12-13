<?php

namespace App\Services\Search;

use App\Models\Post;
use App\Services\Tags\TagResolverService;
use App\Support\Postgres\TextArray;
use App\Support\Postgres\TsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Поиск постов (TZ_DEVELOPER.md 4.1, Фаза 4).
 *
 * - `searchByTags()` — `tags_array @>` (обязательные) и `NOT tags_array &&` (исключённые);
 * - `searchFulltext()` — `search_vector @@ to_tsquery` (веса: теги A, source B);
 * - `searchCombined()` — теги + полнотекст.
 *
 * По умолчанию выборка ограничена активными и не скрытыми постами
 * (`Post::scopeActive()` + `scopeListed()`, ADR-0020); вызывающий может передать
 * собственный базовый запрос.
 *
 * Булева логика тегов: `-тег` — исключить, `+тег` и `тег` — обязательны (AND).
 *
 * B4 ревью 2026-12-12: имена разворачиваются по одобренным алиасам
 * (`TagResolverService::resolve`) — иначе после слияния тега поиск по старому
 * имени (ссылки, закладки) отдавал пустой список.
 */
final class PostSearchService
{
    public function __construct(private readonly TagResolverService $resolver) {}

    /**
     * @param  list<string>  $tags
     * @param  Builder<Post>|null  $query
     * @return Builder<Post>
     */
    public function searchByTags(array $tags, ?Builder $query = null): Builder
    {
        $query ??= $this->baseQuery();

        $parsed = $this->parseTags($tags);

        $required = $this->resolveForSearch($parsed['required']);
        $excluded = $this->resolveForSearch($parsed['excluded']);

        if ($required !== []) {
            $query->whereRaw('tags_array @> ?::text[]', [TextArray::literal($required)]);
        }

        if ($excluded !== []) {
            $query->whereRaw('NOT (tags_array && ?::text[])', [TextArray::literal($excluded)]);
        }

        return $query;
    }

    /**
     * Разворот алиасов best-effort: цикл в данных не должен ронять ленту/поиск.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function resolveForSearch(array $names): array
    {
        try {
            return $this->resolver->resolve($names);
        } catch (ValidationException) {
            Log::warning('tag_alias_cycle_in_search', ['tags' => $names]);

            return array_values(array_unique($names));
        }
    }

    /**
     * @param  Builder<Post>|null  $query
     * @return Builder<Post>
     */
    public function searchFulltext(string $term, ?Builder $query = null): Builder
    {
        $query ??= $this->baseQuery();

        $tsquery = TsQuery::prefix($term);

        if ($tsquery === null) {
            return $query->whereRaw('false');
        }

        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$tsquery]);
    }

    /**
     * @param  list<string>  $tags
     * @param  Builder<Post>|null  $query
     * @return Builder<Post>
     */
    public function searchCombined(array $tags = [], ?string $term = null, ?Builder $query = null): Builder
    {
        $query = $this->searchByTags($tags, $query);

        if ($term !== null && trim($term) !== '') {
            $query = $this->searchFulltext($term, $query);
        }

        return $query;
    }

    /**
     * Базовый запрос: активные и не скрытые посты.
     *
     * `statement_timeout` здесь не ставится: `baseQuery()` вызывается и из
     * `PostController::relatedPosts()` на обычной странице поста, и 5-секундный
     * лимит уезжал на весь рендер страницы (§3.5 ревью 2026-11-28). Лимит
     * ставят точки входа поиска через `StatementTimeout::run()` — API-поиск,
     * API-список с `tags`, веб-лента с `tags` (middleware) и страницы тега/артиста.
     *
     * @return Builder<Post>
     */
    public function baseQuery(): Builder
    {
        return Post::query()->active()->listed();
    }

    /**
     * Разбор строки тегов в список: `" alpha -beta "` → `['alpha', '-beta']`.
     *
     * Чистая нормализация без семантики — её применяет `parseTags()`;
     * используется контроллером ленты и соседями поста (4.5).
     *
     * @return list<string>
     */
    public function parseTagList(string $tags): array
    {
        $parsed = preg_split('/\s+/', trim(mb_strtolower($tags))) ?: [];

        return array_values(array_filter($parsed, static fn (string $tag): bool => $tag !== ''));
    }

    /**
     * Быстрые фильтры ленты: `week` / `month` (иначе без ограничения).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function byPeriod(Builder $query, ?string $period): Builder
    {
        return match ($period) {
            'week' => $query->where('created_at', '>=', now()->subDays(7)),
            'month' => $query->where('created_at', '>=', now()->subDays(30)),
            default => $query,
        };
    }

    /**
     * Разбор пользовательских тегов: `-тег` — исключить, остальные — обязательны.
     *
     * @param  list<string>  $tags
     * @return array{required: list<string>, excluded: list<string>}
     */
    public function parseTags(array $tags): array
    {
        $required = [];
        $excluded = [];

        foreach ($tags as $tag) {
            $normalized = trim(mb_strtolower((string) $tag));

            if ($normalized === '') {
                continue;
            }

            $isExcluded = str_starts_with($normalized, '-');
            $normalized = trim(str_replace(' ', '_', ltrim($normalized, '+-')));

            if ($normalized === '') {
                continue;
            }

            if ($isExcluded) {
                $excluded[] = $normalized;
            } else {
                $required[] = $normalized;
            }
        }

        return [
            'required' => array_values(array_unique($required)),
            'excluded' => array_values(array_unique($excluded)),
        ];
    }
}
