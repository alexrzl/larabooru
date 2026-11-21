<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Подписка на поиск тегов (TZ_DEVELOPER.md 4.2: `tag_subscriptions` —
 * `name`, `tag_query`, `cached_post_ids`, `is_visible_on_profile`).
 */
final class StoreTagSubscriptionRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'tag_query' => ['required', 'string', 'min:1', 'max:500'],
            'is_visible_on_profile' => ['sometimes', 'boolean'],
        ];
    }
}
