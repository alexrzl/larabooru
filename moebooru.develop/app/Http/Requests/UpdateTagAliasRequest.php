<?php

namespace App\Http\Requests;

use App\Models\TagAlias;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление алиаса тега (TZ_DEVELOPER.md 4.3; AI-Фаза 5.2).
 */
final class UpdateTagAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $alias = $this->route('tag_alias');

        return $alias instanceof TagAlias && ($this->user()?->can('approve', $alias) ?? false);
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
        $alias = $this->route('tag_alias');
        $aliasId = $alias instanceof TagAlias ? $alias->getKey() : null;

        return [
            'name' => [
                'sometimes',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('tag_aliases', 'name')->ignore($aliasId),
            ],
            'alias_id' => ['sometimes', 'integer', Rule::exists('tags', 'id')],
            'is_pending' => ['sometimes', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
