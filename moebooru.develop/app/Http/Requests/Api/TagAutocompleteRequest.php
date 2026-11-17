<?php

namespace App\Http\Requests\Api;

use App\Models\Tag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Автодополнение тегов (TZ_DEVELOPER.md 4.1, 7.2; AI-Фаза 4.4).
 *
 * Имена параметров в ТЗ не зафиксированы: `q` — ввод пользователя (минимум
 * `api.autocomplete.min_query_length`), `category` — необязательный фильтр,
 * `limit` — размер подсказки (предел — `api.autocomplete.max_limit`).
 */
final class TagAutocompleteRequest extends FormRequest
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
            'q' => ['required', 'string', 'min:'.(int) config('api.autocomplete.min_query_length'), 'max:100'],
            'category' => ['sometimes', 'nullable', Rule::in($this->categories())],
            'limit' => ['sometimes', 'integer', 'between:1,'.(int) config('api.autocomplete.max_limit')],
        ];
    }

    /**
     * @return list<string>
     */
    private function categories(): array
    {
        return [
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_META,
        ];
    }
}
