<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Чёрный список тегов пользователя (TZ_DEVELOPER.md 4.2: `user_blacklisted_tags.tags` — `text[]`).
 *
 * Принимает строку тегов через пробел и нормализует её в контроллере.
 */
final class UpdateTagBlacklistRequest extends FormRequest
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
            'tags' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
