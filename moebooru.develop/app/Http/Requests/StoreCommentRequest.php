<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание комментария (TZ_DEVELOPER.md 6.1; AI-Фаза 5.2).
 */
final class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Comment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Со страницы поста id приходит маршрутом — тело его не дублирует.
            'post_id' => [
                $this->route('post') instanceof Post ? 'sometimes' : 'required',
                'integer',
                Rule::exists('posts', 'id'),
            ],
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }
}
