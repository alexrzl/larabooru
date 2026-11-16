<?php

namespace App\Http\Requests;

use App\Models\Pool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание пула (TZ_DEVELOPER.md 4.5, 6.3; AI-Фаза 5.2).
 */
final class StorePoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Pool::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],
            'post_ids' => ['nullable', 'array', 'max:500'],
            'post_ids.*' => ['integer', Rule::exists('posts', 'id')],
        ];
    }
}
