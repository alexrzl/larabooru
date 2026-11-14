<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Нативный массив PostgreSQL (`text[]`, TZ_DEVELOPER.md 4.1: массивы — только `text[]`).
 *
 * Laravel не поддерживает `text[]`: стандартный каст `array` сериализует значение
 * в JSON, и PostgreSQL его отвергает. Поэтому значение записывается литералом
 * массива (`{"a","b"}`), а при чтении разбирается обратно в PHP-массив.
 *
 * @implements CastsAttributes<list<string>|null, list<string>|null>
 */
class PostgresArray implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->parse((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->literal(array_map(strval(...), (array) $value));
    }

    /**
     * @param  list<string>  $values
     */
    protected function literal(array $values): string
    {
        $escaped = array_map(
            fn (string $value): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"',
            $values,
        );

        return '{'.implode(',', $escaped).'}';
    }

    /**
     * Разбор литерала массива PostgreSQL: `{a,b}`, `{"a b","c"}`, `{}`.
     *
     * @return list<string>
     */
    protected function parse(string $literal): array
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
