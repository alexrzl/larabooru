<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SearchPostsRequest;
use App\Http\Resources\JsonApi\JsonApiCollection;
use App\Http\Resources\JsonApi\PostResource;
use App\Services\Analytics\AnalyticsService;
use App\Services\Search\PostSearchService;
use App\Support\Postgres\StatementTimeout;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Поиск постов (TZ_DEVELOPER.md 4.1, 7.2; ADR-0009; AI-Фаза 4.4).
 *
 * Тонкий контроллер (TZ_AI.md 0.4): вся логика поиска — в готовом
 * `PostSearchService`, здесь только HTTP и обёртка в JSON:API.
 * Сортировка детерминированная — требование курсорной пагинации.
 */
final class PostSearchController extends Controller
{
    public function __invoke(SearchPostsRequest $request, PostSearchService $search, AnalyticsService $analytics): JsonApiCollection
    {
        $data = $request->validated();

        // Метрика `searches.count` (ТЗ 8.2): пишем нормализованный запрос и теги.
        $analytics->track('searches.count', [
            'query' => $analytics->normalizeQuery((string) ($data['query'] ?? '')),
            'tags' => array_slice((array) ($data['tags'] ?? []), 0, 10),
        ]);

        // B24/§3.5: лимит времени — только вокруг самого поискового запроса;
        // после выполнения `statement_timeout` возвращается к прежнему значению.
        $query = $search->searchCombined($data['tags'] ?? [], $data['query'] ?? null)
            ->guestSafe($request->user())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->user() !== null) {
            $query->with(['favorites' => fn (HasMany $favorites) => $favorites->where('user_id', $request->user()->id)]);
        }

        $posts = StatementTimeout::run(fn () => $query->cursorPaginate(
            (int) ($data['per_page'] ?? config('api.search.per_page')),
            ['*'],
            'cursor',
            $data['cursor'] ?? null,
        ));

        return new JsonApiCollection($posts, PostResource::class);
    }
}
