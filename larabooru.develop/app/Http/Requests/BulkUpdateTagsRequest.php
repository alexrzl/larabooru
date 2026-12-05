<?php

namespace App\Http\Requests;

use App\Models\Tag;
use App\Services\Tags\TagBulkService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Массовая операция над тегами (волна 15).
 *
 * Выделение — только текущая страница списка (60 тегов): больше `ids` — 422.
 * `exists` не исключает мягко удалённые: восстановление обязано их видеть.
 */
final class BulkUpdateTagsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('tags.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.TagBulkService::MAX_TAGS],
            'ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')],
            'action' => ['required', 'string', Rule::in(TagBulkService::ACTIONS)],
            'category' => [
                'nullable',
                'string',
                Rule::in([
                    Tag::CATEGORY_GENERAL,
                    Tag::CATEGORY_ARTIST,
                    Tag::CATEGORY_COPYRIGHT,
                    Tag::CATEGORY_CHARACTER,
                    Tag::CATEGORY_META,
                ]),
                'required_if:action,'.TagBulkService::ACTION_CATEGORY,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => __('tags.bulk_select_required'),
            'ids.max' => __('tags.bulk_too_many', ['max' => TagBulkService::MAX_TAGS]),
            'ids.*.exists' => __('tags.bulk_tag_not_found'),
            'category.required_if' => __('tags.bulk_category_required'),
        ];
    }
}
