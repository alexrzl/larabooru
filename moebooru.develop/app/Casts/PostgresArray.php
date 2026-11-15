<?php

namespace App\Casts;

use App\Support\Postgres\TextArray;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Нативный массив PostgreSQL (`text[]`, TZ_DEVELOPER.md 4.1: массивы — только `text[]`).
 *
 * Laravel не поддерживает `text[]`: стандартный каст `array` сериализует значение
 * в JSON, и PostgreSQL его отвергает. Поэтому значение записывается литералом
 * массива (`{"a","b"}`), а при чтении разбирается обратно в PHP-массив.
 *
 * Формат литерала и разбор — `App\Support\Postgres\TextArray`.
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

        return TextArray::parse((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return TextArray::literal(array_map(strval(...), (array) $value));
    }
}
