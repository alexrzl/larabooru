<?php

namespace App\Http\Requests;

use App\Models\ForumTopic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание сообщения форума (TZ_DEVELOPER.md 6.2; AI-Фаза 5.2).
 *
 * Отдельной политики для `forum_posts` нет, право на ответ даёт `forum.create`
 * (через `ForumTopicPolicy`, ADR-0018).
 */
final class StoreForumPostRequest extends FormRequest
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
            'topic_id' => [
                // Со страницы темы id приходит маршрутом — тело его не дублирует.
                $this->route('topic') instanceof ForumTopic ? 'sometimes' : 'required',
                'integer',
                Rule::exists('forum_topics', 'id'),
            ],
            // Ответ на сообщение: публичный ULID (внутренние id наружу не отдаём).
            'parent_ulid' => ['nullable', 'string', 'size:26'],
            'body' => ['required', 'string', 'min:1', 'max:20000'],
        ];
    }
}
