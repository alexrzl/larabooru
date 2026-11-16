<?php

namespace App\Http\Requests;

use App\Models\ForumTopic;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Создание темы форума (TZ_DEVELOPER.md 6.2; AI-Фаза 5.2).
 */
final class StoreForumTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ForumTopic::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:1', 'max:20000'],
            'is_sticky' => ['sometimes', 'boolean'],
        ];
    }
}
