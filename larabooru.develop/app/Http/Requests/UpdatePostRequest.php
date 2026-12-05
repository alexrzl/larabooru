<?php

namespace App\Http\Requests;

use App\Models\Post;
use App\Services\Posts\PostHierarchyService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Обновление поста (TZ_DEVELOPER.md 7.2; AI-Фаза 5.2).
 *
 * Теги меняются только через `UpdatePostTagsAction` (ADR-0010), поэтому здесь
 * принимается строка тегов, а не массив.
 *
 * Родитель (`parent_id`) принимается как id или ULID (волна 10): значение
 * нормализуется до id, проверяются существование, видимость, «сам себе» и циклы.
 */
final class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && ($this->user()?->can('update', $post) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('parent_id')) {
            return;
        }

        $value = $this->input('parent_id');

        if ($value === null || $value === '') {
            $this->merge(['parent_id' => null]);

            return;
        }

        if (! is_scalar($value)) {
            $this->merge(['parent_id' => 0]);

            return;
        }

        $parent = app(PostHierarchyService::class)->resolve((string) $value);

        // Ненайденный ULID превращаем в 0, чтобы сработало `exists` и появилось
        // понятное сообщение, а не «неверный формат».
        $this->merge(['parent_id' => $parent?->getKey() ?? 0]);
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
            // `deleted_at` исключаем явно: `exists` видит и мягко удалённые строки,
            // а `Post::find()` ниже — нет; без этого родителем стал бы удалённый пост.
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('posts', 'id')->whereNull('deleted_at')],
            'tags' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_warehoused' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.exists' => __('posts.parent_not_found'),
            'parent_id.integer' => __('posts.parent_not_found'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('parent_id')) {
                return;
            }

            $parentId = $this->input('parent_id');

            if ($parentId === null) {
                return;
            }

            $post = $this->route('post');

            if (! $post instanceof Post) {
                return;
            }

            $parentId = (int) $parentId;

            if ($parentId === (int) $post->getKey()) {
                $validator->errors()->add('parent_id', __('posts.parent_self'));

                return;
            }

            // Родитель не меняется — не трогаем (и не ломаем легаси-данные).
            if ((int) ($post->parent_id ?? 0) === $parentId) {
                return;
            }

            if (app(PostHierarchyService::class)->wouldCycle($post, $parentId)) {
                $validator->errors()->add('parent_id', __('posts.parent_cycle'));

                return;
            }

            // Чужой невидимый пост не должен утекать даже фактом существования.
            $parent = Post::query()->find($parentId);

            if ($parent instanceof Post && Gate::denies('view', $parent)) {
                $validator->errors()->add('parent_id', __('posts.parent_not_found'));

                return;
            }

            // Глубина детей — не больше 1 (волна 22): у поста с детьми не может
            // быть родителя, а родителем может быть только корневой пост.
            if ($post->children()->exists()) {
                $validator->errors()->add('parent_id', __('posts.parent_has_children'));

                return;
            }

            if ($parent instanceof Post && $parent->parent_id !== null) {
                $validator->errors()->add('parent_id', __('posts.parent_depth'));
            }
        });
    }
}
