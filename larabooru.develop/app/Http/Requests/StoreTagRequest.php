<?php

namespace App\Http\Requests;

use App\Models\Tag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание тега (TZ_DEVELOPER.md 4.3, ADR-0010; AI-Фаза 5.2).
 */
final class StoreTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Tag::class) ?? false;
    }

    /**
     * Имена тегов в БД — нижний регистр, разделитель `_` (ADR-0010).
     */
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
        return [
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', Rule::unique('tags', 'name')],
            'category' => ['required', Rule::in($this->categories())],
            'is_ambiguous' => ['sometimes', 'boolean'],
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
