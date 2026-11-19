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
        // Веб-форма передаёт пост маршрутом (`/posts/{post:ulid}/flag`),
        // API — телом запроса (`post_id`).
        $post = $this->route('post');

        if (! $post instanceof Post) {
            $postId = $this->input('post_id');
            $post = is_numeric($postId) ? Post::query()->find((int) $postId) : null;
        }

        return $post instanceof Post && ($this->user()?->can('flag', $post) ?? false);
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
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
