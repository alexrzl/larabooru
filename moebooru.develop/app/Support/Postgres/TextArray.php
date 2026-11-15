<?php

namespace App\Support\Postgres;

/**
 * Литералы нативного массива PostgreSQL (`text[]`, TZ_DEVELOPER.md 4.1).
 *
 * Используется кастомным кастом `App\Casts\PostgresArray` и запросами поиска
 * (`tags_array @> ?::text[]`).
 */
final class TextArray
{
    /**
     * Литерал массива: `['a','b']` → `{"a","b"}` (пустой массив → `{}`).
     *
     * @param  list<string>  $values
     */
    public static function literal(array $values): string
    {
        $escaped = array_map(
            static fn (string $value): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"',
            $values,
        );

        return '{'.implode(',', $escaped).'}';
    }

    /**
     * Разбор литерала массива PostgreSQL: `{a,b}`, `{"a b","c"}`, `{}`.
     *
     * @return list<string>
     */
    public static function parse(string $literal): array
    {
        $inner = trim($literal, '{}');

        if ($inner === '') {
            return [];
        }

        $values = [];
        $buffer = '';
        $inQuotes = false;
        $escaped = false;

        for ($i = 0, $length = strlen($inner); $i < $length; $i++) {
            $char = $inner[$i];

            if ($escaped) {
                $buffer .= $char;
                $escaped = false;

                continue;
            }

            if ($char === '\\') {
                $escaped = true;

                continue;
            }

            if ($char === '"') {
                $inQuotes = ! $inQuotes;

                continue;
            }

            if ($char === ',' && ! $inQuotes) {
                $values[] = $buffer;
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        $values[] = $buffer;

        return $values;
    }
}
