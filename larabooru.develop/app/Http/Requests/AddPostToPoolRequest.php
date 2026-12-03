<?php

namespace App\Http\Requests;

use App\Models\Pool;
use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Добавление поста в пул (TZ_DEVELOPER.md 6.3; AI-Фаза 5.2, волна 10).
 *
 * `post_id` принимается как числовой id **или** ULID (в интерфейсе пула
 * пользователь видит ULID). Значение нормализуется до id, дальше работают
 * обычные правила `exists`/`unique`.
 */
final class AddPostToPoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pool = $this->route('pool');

        return $pool instanceof Pool && ($this->user()?->can('update', $pool) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('post_id');

        if ($value === null || $value === '') {
            return;
        }

        if (! is_scalar($value)) {
            $this->merge(['post_id' => 0]);

            return;
        }

        $value = trim((string) $value);

        if (ctype_digit($value)) {
            $this->merge(['post_id' => (int) $value]);

            return;
        }

        // ULID → id; ненайденный оставляем как 0, чтобы сработало `exists`
        // с понятным сообщением «пост не найден».
        $post = Post::query()->where('ulid', Str::upper($value))->first();
        $this->merge(['post_id' => $post?->getKey() ?? 0]);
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
                // Мягко удалённый пост в пул не добавляем (см. `resolvePost()`).
                Rule::exists('posts', 'id')->whereNull('deleted_at'),
                Rule::unique('pool_post', 'post_id')->where('pool_id', $poolId),
            ],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'post_id.exists' => __('common.post_not_found'),
            'post_id.unique' => __('pools.post_already_added'),
            'post_id.integer' => __('common.post_not_found'),
        ];
    }
}
