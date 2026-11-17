<?php

namespace App\Http\Resources\JsonApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Базовый ресурс JSON:API (TZ_DEVELOPER.md 7.2, AI-Фаза 5).
 *
 * В Laravel 13 класса `JsonApiResource` нет (есть только `JsonResource`), поэтому
 * документ собирается здесь: `data.type`, `data.id`, `attributes`, `relationships`,
 * `links.self`, `included`, поддержка sparse fieldsets и includes.
 *
 * Один и тот же класс используется и для API v1 (JSON:API-документ через
 * `toResponse()`), и для Inertia-props (TZ 10.1: обычный `JsonResource` —
 * `toArray()` возвращает только атрибуты).
 */
abstract class JsonApiResource extends JsonResource
{
    /**
     * Тип ресурса в JSON:API (`posts`, `tags`, …).
     */
    abstract public function type(): string;

    /**
     * Связи: имя => класс ресурса.
     *
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [];
    }

    public function toResponse($request): JsonResponse
    {
        /** @var Request $request */
        $document = new JsonApiDocument($request);

        $data = $this->toDocument($request, $document);

        $payload = ['data' => $data, 'links' => ['self' => $this->selfLink($request)]];

        if ($document->included() !== []) {
            $payload['included'] = $document->included();
        }

        return $this->jsonResponse($payload);
    }

    /**
     * `data`-объект ресурса; раскрытые связи складываются в документ.
     *
     * @return array<string, mixed>
     */
    public function toDocument(Request $request, JsonApiDocument $document): array
    {
        $type = $this->type();
        $fields = $document->fieldsFor($type);

        $attributes = $this->filterFields($this->filter((array) $this->toArray($request)), $fields);

        $data = [
            'type' => $type,
            'id' => $this->resourceId(),
        ];

        if ($attributes !== []) {
            $data['attributes'] = $attributes;
        }

        $relationships = [];

        foreach ($this->relationships($request) as $name => $class) {
            if ($fields !== null && ! in_array($name, $fields, true)) {
                continue;
            }

            if (! $this->resource->relationLoaded($name)) {
                continue;
            }

            $relationships[$name] = $this->relationshipDocument($request, $document, $name, $class);
        }

        if ($relationships !== []) {
            $data['relationships'] = $relationships;
        }

        return $data;
    }

    /**
     * Идентификатор ресурса: ULID для публичных сущностей, иначе первичный ключ.
     */
    protected function resourceId(): string
    {
        $ulid = data_get($this->resource, 'ulid');

        return (string) ($ulid ?? $this->resource->getKey());
    }

    protected function selfLink(Request $request): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function jsonResponse(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Content-Type' => 'application/vnd.api+json']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>|null  $fields
     * @return array<string, mixed>
     */
    private function filterFields(array $attributes, ?array $fields): array
    {
        if ($fields === null) {
            return $attributes;
        }

        return array_intersect_key($attributes, array_flip($fields));
    }

    /**
     * @param  class-string<JsonApiResource>  $class
     * @return array<string, mixed>
     */
    private function relationshipDocument(Request $request, JsonApiDocument $document, string $name, string $class): array
    {
        $relation = $this->resource->getRelation($name);

        if ($relation instanceof Collection || is_array($relation)) {
            $items = $relation instanceof Collection ? $relation : collect($relation);

            $identifiers = [];

            foreach ($items as $item) {
                $resource = new $class($item);
                $identifiers[] = [
                    'type' => $resource->type(),
                    'id' => $resource->resourceId(),
                ];

                if ($document->shouldInclude($name)) {
                    $document->addIncluded($resource->toDocument($request, $document));
                }
            }

            return ['data' => $identifiers];
        }

        if ($relation === null) {
            return ['data' => null];
        }

        $resource = new $class($relation);

        if ($document->shouldInclude($name)) {
            $document->addIncluded($resource->toDocument($request, $document));
        }

        return ['data' => [
            'type' => $resource->type(),
            'id' => $resource->resourceId(),
        ]];
    }

    /**
     * Метаданные пагинации для коллекций (offset- и cursor-пагинаторы).
     *
     * @return array{meta: array<string, mixed>, links: array<string, mixed>}
     */
    public static function paginationMeta(mixed $paginator): array
    {
        if ($paginator instanceof AbstractCursorPaginator) {
            return [
                'meta' => [
                    'per_page' => $paginator->perPage(),
                    'next_cursor' => $paginator->nextCursor()?->encode(),
                    'prev_cursor' => $paginator->previousCursor()?->encode(),
                    'has_more' => $paginator instanceof CursorPaginator ? $paginator->hasMorePages() : null,
                ],
                'links' => [
                    'self' => $paginator->url($paginator->cursor()),
                    'next' => $paginator->nextPageUrl(),
                    'prev' => $paginator->previousPageUrl(),
                ],
            ];
        }

        if ($paginator instanceof AbstractPaginator) {
            return [
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'last_page' => $paginator instanceof LengthAwarePaginator ? $paginator->lastPage() : null,
                    'total' => $paginator instanceof LengthAwarePaginator ? $paginator->total() : null,
                ],
                'links' => [
                    'self' => $paginator->url($paginator->currentPage()),
                    'next' => method_exists($paginator, 'nextPageUrl') ? $paginator->nextPageUrl() : null,
                    'prev' => $paginator->previousPageUrl(),
                ],
            ];
        }

        return ['meta' => [], 'links' => []];
    }
}
