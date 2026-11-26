<?php

namespace App\Http\Requests;

use App\Models\Tag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление тега (TZ_DEVELOPER.md 4.3, ADR-0010; AI-Фаза 5.2).
 */
final class UpdateTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tag = $this->route('tag');

        return $tag instanceof Tag && ($this->user()?->can('update', $tag) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge([
                'name' => str_replace(' ', '_', mb_strtolower(trim($name))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tag = $this->route('tag');
        $tagId = $tag instanceof Tag ? $tag->getKey() : null;

        return [
            'name' => [
                'sometimes',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('tags', 'name')->ignore($tagId),
            ],
            'category' => [
                'sometimes',
                Rule::in([
                    Tag::CATEGORY_GENERAL,
                    Tag::CATEGORY_ARTIST,
                    Tag::CATEGORY_COPYRIGHT,
                    Tag::CATEGORY_CHARACTER,
                    Tag::CATEGORY_META,
                ]),
            ],
            'is_ambiguous' => ['sometimes', 'boolean'],
            'is_protected' => ['sometimes', 'boolean'],
        ];
    }
}
