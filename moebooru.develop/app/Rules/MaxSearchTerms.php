<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Потолок числа термов в строке поиска (С11 пост-ревью 2026-11-23).
 *
 * `?tags=cat ears ...` разбивается пробелами: каждый терм — отдельное условие
 * в `tags_array @>` / `to_tsquery`. Сотни термов дают дорогой план, поэтому
 * запрос сверх лимита отклоняется как ошибка валидации (422), а не режется
 * молча — иначе пользователь не поймёт, почему поиск «не тот».
 */
final class MaxSearchTerms implements ValidationRule
{
    public function __construct(private readonly int $max = 20) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $terms = preg_split('/\s+/u', trim($value)) ?: [];
        $terms = array_values(array_filter($terms, static fn (string $term): bool => $term !== ''));

        if (count($terms) > $this->max) {
            $fail(__('posts.search_too_many_terms', ['max' => $this->max]));
        }
    }
}
