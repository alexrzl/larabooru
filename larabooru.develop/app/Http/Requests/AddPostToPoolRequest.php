<?php

namespace App\Http\Requests;

use App\Models\Pool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Добавление поста в пул (TZ_DEVELOPER.md 6.3; AI-Фаза 5.2).
 */
final class AddPostToPoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pool = $this->route('pool');

        return $pool instanceof Pool && ($this->user()?->can('update', $pool) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pool = $this->route('pool');
        $poolId = $pool instanceof Pool ? $pool->getKey() : null;

        return [
            'post_id' => [
                'required',
                'integer',
                Rule::exists('posts', 'id'),
                Rule::unique('pool_post', 'post_id')->where('pool_id', $poolId),
            ],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
