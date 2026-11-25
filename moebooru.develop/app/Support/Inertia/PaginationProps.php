<?php

namespace App\Support\Inertia;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Props пагинации для Inertia-страниц (docs/props-contract.md 10.3).
 *
 * Контракт фиксирует форму `{data, meta: {current_page, last_page, per_page,
 * total}, links: [{url, label, active}]}`. Стандартный ответ Laravel-ресурса
 * даёт другую форму (`links` — объект `{first,last,prev,next}`, а массив ссылок
 * лежит в `meta.links`), поэтому набор собирается здесь — тогда контроллеры
 * остаются тонкими, а форма props одинакова на всех страницах.
 *
 * @phpstan-type PageLink array{url: string|null, label: string, active: bool}
 */
final class PaginationProps
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @param  class-string<JsonResource>  $resource
     * @return array{
     *     data: mixed,
     *     meta: array{current_page: int, last_page: int, per_page: int, total: int},
     *     links: list<PageLink>
     * }
     */
    public static function wrap(LengthAwarePaginator $paginator, string $resource): array
    {
        return [
            'data' => $resource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'links' => array_values(array_map(
                static fn (array $link): array => [
                    'url' => $link['url'],
                    // Н11 пост-ревью 2026-11-23: Laravel отдаёт метки с HTML-сущностями
                    // (`&laquo; Previous`). Декодируем на сервере, чтобы фронт рендерил
                    // их как обычный текст, а не через `{@html}` (единственный
                    // неэкранированный сток на фронте).
                    'label' => html_entity_decode((string) $link['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'active' => (bool) $link['active'],
                ],
                $paginator->linkCollection()->all(),
            )),
        ];
    }
}
