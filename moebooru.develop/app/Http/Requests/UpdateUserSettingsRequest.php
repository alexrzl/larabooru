<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Настройки пользователя через API v1 (TZ_DEVELOPER.md 4.2, 7.2; AI-Фаза 5.2).
 *
 * Inertia-страница настроек использует запросы из `Settings\*` (starter kit);
 * этот класс — для публичного API.
 */
final class UpdateUserSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'between:10,100'],
            'default_image_size' => ['sometimes', Rule::in(['sample', 'preview', 'original'])],
            'show_samples' => ['sometimes', 'boolean'],
            'hide_ads' => ['sometimes', 'boolean'],
            'receive_dmails' => ['sometimes', 'boolean'],
            'comment_filter' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
