<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Pool;
use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Удаление поста из пула (волна 23).
 *
 * Тело необязательно: без него убирается только сам пост. Опции:
 * - `with_children` — убрать из пула и его дочерние посты;
 * - `new_parent_ulid` — назначить нового родителя детям (глобально) и убрать
 *   из пула старого родителя; новый родитель — ребёнок из этого же пула.
 */
final class RemovePostFromPoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pool = $this->route('pool');
        $user = $this->user();

        if (! $pool instanceof Pool || $user === null || ! $user->can('update', $pool)) {
            return false;
        }

        // Переназначение родителя меняет иерархию глобально — только стафф
        // (в вебе мастер удаления поста тоже доступен только стаффу).
        return ! $this->filled('new_parent_ulid')
            || $user->hasAnyRole(['moderator', 'admin']);
    }

    protected function prepareForValidation(): void
    {
        $parentUlid = $this->input('new_parent_ulid');

        if (is_string($parentUlid)) {
            $trimmed = trim($parentUlid);
            $this->merge(['new_parent_ulid' => $trimmed === '' ? null : Str::upper($trimmed)]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'with_children' => ['sometimes', 'boolean'],
            'new_parent_ulid' => ['nullable', 'string', 'size:26'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_parent_ulid.size' => __('posts.parent_not_found'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $pool = $this->route('pool');
            $post = $this->route('post');

            if (! $pool instanceof Pool || ! $post instanceof Post) {
                return;
            }

            $newParentUlid = $this->input('new_parent_ulid');

            if ($newParentUlid === null || $newParentUlid === '') {
                return;
            }

            if ((bool) $this->input('with_children', false)) {
                $validator->errors()->add(
                    'new_parent_ulid',
                    __('pools.remove_options_conflict'),
                );

                return;
            }

            $child = Post::query()
                ->where('ulid', (string) $newParentUlid)
                ->where('parent_id', $post->getKey())
                ->first();

            if (! $child instanceof Post || ! $pool->posts()->whereKey($child->getKey())->exists()) {
                $validator->errors()->add(
                    'new_parent_ulid',
                    __('posts.delete_parent_not_child'),
                );
            }
        });
    }

    /**
     * @return array{with_children: bool, new_parent_ulid: string|null}
     */
    public function options(): array
    {
        $validated = $this->validated();

        return [
            'with_children' => (bool) ($validated['with_children'] ?? false),
            'new_parent_ulid' => isset($validated['new_parent_ulid'])
                ? (string) $validated['new_parent_ulid']
                : null,
        ];
    }
}
