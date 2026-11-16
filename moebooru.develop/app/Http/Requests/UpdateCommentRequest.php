<?php

namespace App\Http\Requests;

use App\Models\Comment;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Обновление комментария (TZ_DEVELOPER.md 6.1; AI-Фаза 5.2).
 *
 * Правка доступна тому же кругу, что и удаление — автор или стафф: в матрице прав
 * (ADR-0018) есть только `comments.create` / `comments.delete` / `comments.moderate`,
 * отдельного `comments.update` нет, поэтому способность — `delete`.
 */
final class UpdateCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $comment = $this->route('comment');

        return $comment instanceof Comment && ($this->user()?->can('delete', $comment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }
}
