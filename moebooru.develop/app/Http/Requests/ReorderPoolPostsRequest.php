<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Порядок постов в пуле (AI-Фаза 8: `PoolPostController::reorder`).
 *
 * Принимает список `post_id` в нужном порядке — sequence пересчитывается по позиции.
 * Drag&drop-интерфейс — зона разработчика (`TZ_DEVELOPER.md`).
 */
final class ReorderPoolPostsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'post_ids' => ['required', 'array', 'min:1'],
            'post_ids.*' => ['integer', Rule::exists('posts', 'id')],
        ];
    }
}
