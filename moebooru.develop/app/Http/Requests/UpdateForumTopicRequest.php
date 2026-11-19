<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Правка темы форума (TZ_AI.md Фаза 7.7): автор меняет заголовок, стафф —
 * ещё и закрепление/закрытие. Закрепление применяет контроллер, только если
 * у пользователя есть `forum.moderate` (см. `ForumTopicController::update`).
 */
final class UpdateForumTopicRequest extends FormRequest
{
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
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'is_sticky' => ['sometimes', 'boolean'],
            'is_locked' => ['sometimes', 'boolean'],
        ];
    }
}
