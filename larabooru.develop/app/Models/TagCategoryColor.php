<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Цвет группы тега (TZ_DEVELOPER.md 4.3, ADR-0010).
 *
 * Ключ — категория тега (`general`, `artist`, `copyright`, `character`, `meta`),
 * значение — HEX `#RRGGBB`. Назначается администратором.
 */
#[Fillable(['category', 'color'])]
class TagCategoryColor extends Model
{
    protected $primaryKey = 'category';

    protected $keyType = 'string';

    public $incrementing = false;
}
