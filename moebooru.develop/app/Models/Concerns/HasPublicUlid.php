<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Публичный ULID (TZ_DEVELOPER.md 4.1: `ulid char(26) unique`, внутренний PK — bigserial).
 *
 * `Illuminate\Database\Eloquent\Concerns\HasUlids` не подходит: он делает первичный
 * ключ строкой. Здесь ULID пишется в отдельную колонку `ulid` при создании модели.
 */
trait HasPublicUlid
{
    protected static function bootHasPublicUlid(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', (string) Str::ulid());
            }
        });
    }
}
