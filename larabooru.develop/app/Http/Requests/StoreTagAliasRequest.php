<?php

namespace App\Http\Requests;

use App\Models\TagAlias;
use App\Rules\TagNotProtected;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание алиаса тега (TZ_DEVELOPER.md 4.3; AI-Фаза 5.2).
 */
final class StoreTagAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TagAlias::class) ?? false;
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
        return [
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', Rule::unique('tag_aliases', 'name')],
            'alias_id' => ['required', 'integer', Rule::exists('tags', 'id'), new TagNotProtected],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
