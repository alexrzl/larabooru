<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление поста (TZ_DEVELOPER.md 7.2; AI-Фаза 5.2).
 *
 * Теги меняются только через `UpdatePostTagsAction` (ADR-0010), поэтому здесь
 * принимается строка тегов, а не массив.
 */
final class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && ($this->user()?->can('update', $post) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // posts.source — varchar(255) (TZ_DEVELOPER.md 4.2).
            'source' => ['sometimes', 'nullable', 'url', 'max:255'],
            'rating' => ['sometimes', Rule::in([Post::RATING_SAFE, Post::RATING_QUESTIONABLE, Post::RATING_EXPLICIT])],
            'visibility' => ['sometimes', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED, Post::VISIBILITY_PRIVATE])],
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('posts', 'id')],
            'tags' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_warehoused' => ['sometimes', 'boolean'],
        ];
    }
}
