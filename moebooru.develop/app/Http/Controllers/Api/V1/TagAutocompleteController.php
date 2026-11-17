<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TagAutocompleteRequest;
use App\Http\Resources\JsonApi\JsonApiCollection;
use App\Http\Resources\JsonApi\TagResource;
use App\Models\Tag;

/**
 * Автодополнение тегов (TZ_DEVELOPER.md 4.1, 7.2; AI-Фаза 4.4).
 *
 * Тонкий контроллер: поиск тегов — в готовом скоупе `Tag::scopeSearch()`
 * (префиксный `tsquery` + `pg_trgm` для опечаток, ADR-0004), здесь только
 * HTTP, лимит подсказок и обёртка в JSON:API. Список — top-N, без пагинации.
 */
final class TagAutocompleteController extends Controller
{
    public function __invoke(TagAutocompleteRequest $request): JsonApiCollection
    {
        $data = $request->validated();

        $tags = Tag::query()
            ->search($data['q'], $data['category'] ?? null)
            ->limit((int) ($data['limit'] ?? config('api.autocomplete.limit')))
            ->get();

        return new JsonApiCollection($tags, TagResource::class);
    }
}
