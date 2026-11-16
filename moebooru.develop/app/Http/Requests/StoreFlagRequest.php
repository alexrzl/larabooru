<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Жалоба на пост (TZ_DEVELOPER.md 6.5; AI-Фаза 5.2).
 *
 * Пост передаётся телом запроса, поэтому политика проверяется по нему.
 */
final class StoreFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $postId = $this->input('post_id');

        $post = is_numeric($postId) ? Post::query()->find((int) $postId) : null;

        return $post instanceof Post && ($this->user()?->can('flag', $post) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'post_id' => ['required', 'integer', Rule::exists('posts', 'id')],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
