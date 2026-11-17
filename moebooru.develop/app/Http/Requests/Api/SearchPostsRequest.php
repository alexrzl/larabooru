<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Поиск постов (TZ_DEVELOPER.md 4.1, 7.2; AI-Фаза 4.4).
 *
 * Имена параметров в ТЗ не зафиксированы (есть только URL `/api/v1/posts/search`),
 * поэтому приняты: `tags` — список строк (`-тег` исключает, `+тег`/`тег` обязателен),
 * `query` — полнотекст, `per_page` (предел — `api.search.max_per_page`) и `cursor`
 * для курсорной пагинации (ADR-0009).
 */
final class SearchPostsRequest extends FormRequest
{
    /**
     * Доступ к эндпоинту регулируется маршрутом (`api.public_read`, config/api.php).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 20 тегов — практический предел запроса, чтобы не собирать гигантские `@>`.
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:100'],
            'query' => ['sometimes', 'nullable', 'string', 'max:200'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.(int) config('api.search.max_per_page')],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
