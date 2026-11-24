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
    /**
     * ULID ставим сразу при создании модели, а не только в событии `creating`.
     *
     * Сидеры запускаются с отключёнными событиями (`WithoutModelEvents` в
     * `DatabaseSeeder`), поэтому `creating` не срабатывает, а колонка `ulid`
     * объявлена NOT NULL — вставка падала с
     * `null value in column "ulid" of relation "posts"`.
     *
     * Обращаемся к `$this->attributes` напрямую: `getAttribute()` при включённом
     * `preventAccessingMissingAttributes` на отсутствующем ключе бросает исключение.
     */
    protected function initializeHasPublicUlid(): void
    {
        if (empty($this->attributes['ulid'] ?? null)) {
            $this->attributes['ulid'] = (string) Str::ulid();
        }
    }

    protected static function bootHasPublicUlid(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', (string) Str::ulid());
            }
        });
    }
}
