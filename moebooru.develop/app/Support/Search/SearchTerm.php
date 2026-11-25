<?php

namespace App\Support\Search;

/**
 * Очистка пользовательского поискового запроса для LIKE/ILIKE (Н1 пост-ревью 2026-11-23).
 *
 * `%` и `_` — wildcard-символы SQL LIKE. Если не вырезать их из ввода, запрос
 * `q=%` превращается в «совпадение со всеми строками» (в API-поиске художников
 * так можно было обойти фильтр и получить весь список одним запросом).
 *
 * Осознанно вырезаем, а не экранируем: поведение совпадает с веб-поиском
 * (`ArtistController`, `UserSearchController`, `AdminUserController`), где
 * wildcard из пользовательского ввода всегда игнорировался.
 */
final class SearchTerm
{
    public static function clean(mixed $term): string
    {
        // `?q[]=x` разбирается в массив: приведение к строке дало бы warning
        // «Array to string conversion», поэтому не-скалярные значения — пустой терм.
        if (! is_scalar($term)) {
            return '';
        }

        return str_replace(['%', '_'], '', trim((string) $term));
    }
}
