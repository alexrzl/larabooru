<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Pool;
use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Удаление поста с выбором судьбы семьи и пулов (волна 20).
 *
 * Тело необязательно: без него поведение прежнее (`keep` + все пулы остаются).
 * Все действия проверяются здесь по форме, права на пулы — в
 * `DeletePostAction` через `PoolPolicy` (403).
 */
final class DeletePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && ($this->user()?->can('delete', $post) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('family_action')) {
            $this->merge(['family_action' => 'keep']);
        }

        $parentUlid = $this->input('new_parent_ulid');

        if (is_string($parentUlid)) {
            $this->merge(['new_parent_ulid' => Str::upper(trim($parentUlid))]);
        }

        if ($this->has('pool_actions') && ! is_array($this->input('pool_actions'))) {
            $this->merge(['pool_actions' => []]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'family_action' => ['sometimes', 'string', 'in:keep,reparent'],
            'new_parent_ulid' => ['nullable', 'string', 'size:26', 'required_if:family_action,reparent'],
            'pool_actions' => ['sometimes', 'array', 'max:100'],
            'pool_actions.*.ulid' => ['required', 'string', 'size:26', 'distinct'],
            'pool_actions.*.action' => ['required', 'string', 'in:keep,clear,delete'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'family_action.in' => __('posts.delete_invalid_family_action'),
            'new_parent_ulid.required_if' => __('posts.delete_parent_required'),
            'new_parent_ulid.size' => __('posts.parent_not_found'),
            'pool_actions.*.action.in' => __('posts.delete_invalid_pool_action'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $post = $this->route('post');

            if (! $post instanceof Post) {
                return;
            }

            if ($this->input('family_action') === 'reparent') {
                $child = Post::query()
                    ->where('ulid', (string) $this->input('new_parent_ulid'))
                    ->where('parent_id', $post->getKey())
                    ->first();

                if (! $child instanceof Post) {
                    $validator->errors()->add(
                        'new_parent_ulid',
                        __('posts.delete_parent_not_child'),
                    );
                }
            }

            $seen = [];

            /** @var array<int, mixed> $rows */
            $rows = (array) $this->input('pool_actions', []);

            foreach ($rows as $index => $row) {
                $ulid = is_array($row) ? Str::upper((string) ($row['ulid'] ?? '')) : '';
                $pool = Pool::query()->where('ulid', $ulid)->first();

                if (! $pool instanceof Pool || ! $post->pools()->whereKey($pool->getKey())->exists()) {
                    $validator->errors()->add(
                        "pool_actions.$index.ulid",
                        __('pools.not_in_pool'),
                    );

                    continue;
                }

                if (isset($seen[$pool->getKey()])) {
                    $validator->errors()->add(
                        "pool_actions.$index.ulid",
                        __('posts.delete_pool_duplicate'),
                    );
                }

                $seen[$pool->getKey()] = true;
            }
        });
    }

    /**
     * Нормализованные данные для `DeletePostAction`.
     *
     * @return array{
     *     family_action: string,
     *     new_parent_ulid: string|null,
     *     pool_actions: list<array{ulid: string, action: string}>
     * }
     */
    public function options(): array
    {
        $validated = $this->validated();

        /** @var array<int, array{ulid: string, action: string}> $rows */
        $rows = (array) ($validated['pool_actions'] ?? []);

        return [
            'family_action' => (string) ($validated['family_action'] ?? 'keep'),
            'new_parent_ulid' => isset($validated['new_parent_ulid'])
                ? (string) $validated['new_parent_ulid']
                : null,
            'pool_actions' => array_values(array_map(
                static fn (array $row): array => [
                    'ulid' => Str::upper((string) $row['ulid']),
                    'action' => (string) $row['action'],
                ],
                $rows,
            )),
        ];
    }
}
