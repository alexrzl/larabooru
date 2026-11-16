<?php

namespace App\Http\Requests;

use App\Models\Comment;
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
            'post_id' => ['required', 'integer', Rule::exists('posts', 'id')],
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }
}
