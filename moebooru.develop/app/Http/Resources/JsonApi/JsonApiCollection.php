<?php

namespace App\Http\Resources\JsonApi;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Коллекция JSON:API (TZ_DEVELOPER.md 7.2, AI-Фаза 5).
 *
 * Принимает модели/пагинатор и класс ресурса, отдаёт `data[]` + общий `included`
 * (дедупликация по `type:id`) + `meta`/`links` пагинации. Не наследует
 * `ResourceCollection`, потому что базовый `JsonApiResource` абстрактный
 * (автоматическое оборачивание элементов ему недоступно).
 */
final class JsonApiCollection implements Responsable
{
    /**
     * @param  class-string<JsonApiResource>  $resourceClass
     */
    public function __construct(
        private readonly mixed $items,
        private readonly string $resourceClass,
    ) {}

    public function toResponse($request): Response
    {
        /** @var Request $request */
        $document = new JsonApiDocument($request);

        $data = [];

        foreach ($this->collectItems() as $item) {
            $class = $this->resourceClass;
            $data[] = (new $class($item))->toDocument($request, $document);
        }

        $payload = ['data' => $data];

        $pagination = JsonApiResource::paginationMeta($this->items);

        if ($pagination['meta'] !== []) {
            $payload['meta'] = $pagination['meta'];
        }

        $links = array_filter($pagination['links'], static fn (mixed $url): bool => $url !== null);

        if ($links !== []) {
            $payload['links'] = $links;
        }

        if ($document->included() !== []) {
            $payload['included'] = $document->included();
        }

        return response()->json($payload, 200, ['Content-Type' => 'application/vnd.api+json']);
    }

    /**
     * @return Collection<int, mixed>
     */
    private function collectItems(): Collection
    {
        if ($this->items instanceof AbstractPaginator || $this->items instanceof AbstractCursorPaginator) {
            /** @var array<int, mixed> $items */
            $items = $this->items->items();

            return collect($items);
        }

        if ($this->items instanceof Collection) {
            return $this->items;
        }

        return collect(is_iterable($this->items) ? $this->items : []);
    }
}
