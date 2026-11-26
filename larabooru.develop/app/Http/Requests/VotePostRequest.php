<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Голос за пост (TZ_DEVELOPER.md 6.4: `POST /api/v1/posts/{ulid}/vote`; AI-Фаза 5.2).
 */
final class VotePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && ($this->user()?->can('vote', $post) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'score' => ['required', 'integer', Rule::in([1, -1])],
        ];
    }
}
