<?php

namespace App\Http\Requests;

use App\Rules\MaxSearchTerms;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Поиск постов: страница `/posts` и `GET /api/v1/posts` (С11 пост-ревью 2026-11-23).
 *
 * Один запрос на оба входа, чтобы потолки термов и длины строки совпадали.
 * `POST /api/v1/posts/search` принимает `tags` массивом и проверяется своим
 * `App\Http\Requests\Api\SearchPostsRequest` — там те же значения из config/search.php.
 * Остальные параметры (`rating`, `sort`, `per_page`, `cursor`) проверяются
 * контроллерами: их набор у веба и API разный.
 */
final class SearchPostsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxTerms = (int) config('search.max_tags', 20);
        $maxLength = (int) config('search.max_query_length', 200);

        return [
            // В вебе и в GET API теги приходят строкой через пробел.
            'tags' => ['nullable', 'string', 'max:'.$maxLength, new MaxSearchTerms($maxTerms)],
        ];
    }
}
