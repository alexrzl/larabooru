<?php

namespace App\Support\Postgres;

/**
 * Построение `tsquery` для полнотекстового поиска (TZ_DEVELOPER.md 4.1).
 *
 * `to_tsquery()` не принимает произвольный пользовательский ввод (операторы `&`, `|`,
 * `!`, `:` имеют смысл), поэтому строка санитизируется: остаются буквы, цифры,
 * `_`, `-` и пробелы, каждое слово превращается в префиксный терм (`слово:*`).
 */
final class TsQuery
{
    /**
     * Префиксный `tsquery` (`'cat:* & ears:*'`); `null` — если осмысленных слов нет.
     */
    public static function prefix(string $term): ?string
    {
        $clean = preg_replace('/[^\p{L}\p{N}_\-\s]+/u', ' ', $term) ?? '';

        $words = preg_split('/\s+/u', trim($clean)) ?: [];

        $words = array_values(array_filter(
            $words,
            static fn (string $word): bool => $word !== '' && trim($word, '-') !== '',
        ));

        if ($words === []) {
            return null;
        }

        return implode(' & ', array_map(
            static fn (string $word): string => $word.':*',
            $words,
        ));
    }
}
