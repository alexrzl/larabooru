<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Цвет группы тега (TZ_DEVELOPER.md 4.3, ADR-0010).
 *
 * Ключ — категория тега (`general`, `artist`, `copyright`, `character`, `meta`),
 * значение — HEX `#RRGGBB`. Назначается администратором.
 *
 * Shared-prop `tagColors` кэшируется навсегда (B2, волна 4), поэтому любое
 * изменение строки сбрасывает кэш — включая сидеры и тесты.
 */
#[Fillable(['category', 'color'])]
class TagCategoryColor extends Model
{
    public const CACHE_KEY = 'tag_colors';

    protected $primaryKey = 'category';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function booted(): void
    {
        $invalidate = static function (): void {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }
}
