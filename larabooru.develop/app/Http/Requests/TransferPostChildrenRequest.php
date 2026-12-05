<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Передача детей другому родителю без удаления (волна 24).
 *
 * Новый родитель — один из дочерних постов; остальные дети (глобально)
 * переходят к нему, старый родитель остаётся на сайте и в пулах.
 */
final class TransferPostChildrenRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post
            && ($this->user()?->can('transferChildren', $post) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('new_parent_ulid');

        if (is_string($value)) {
            $this->merge(['new_parent_ulid' => Str::upper(trim($value))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'new_parent_ulid' => ['required', 'string', 'size:26'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_parent_ulid.required' => __('posts.delete_parent_required'),
            'new_parent_ulid.size' => __('posts.parent_not_found'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $post = $this->route('post');

            if (! $post instanceof Post) {
                return;
            }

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
        });
    }
}
