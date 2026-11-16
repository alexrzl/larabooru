<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Профиль пользователя через API v1 (TZ_DEVELOPER.md 4.2, 7.2; AI-Фаза 5.2).
 *
 * Inertia-страница профиля использует `Settings\ProfileUpdateRequest` (starter kit);
 * этот класс — для публичного API (bio и аватар).
 */
final class UpdateUserProfileRequest extends FormRequest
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
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'avatar' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
