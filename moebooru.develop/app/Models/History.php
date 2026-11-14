<?php

namespace App\Models;

use Database\Factories\HistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Группировка изменений для аудита (TZ_AI.md 2.12, TZ_DEVELOPER.md 4.3).
 * Append-only: только `created_at`. `group_by_table`/`group_by_id` — полиморфная
 * ссылка на изменённую сущность (FK нет — аудит переживает удаление).
 */
#[Fillable(['user_id', 'group_by_id', 'group_by_table', 'aux', 'created_at'])]
class History extends Model
{
    /** @use HasFactory<HistoryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aux' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return HasMany<HistoryChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(HistoryChange::class);
    }

    /** @return MorphTo<Model, $this> */
    public function groupBy(): MorphTo
    {
        return $this->morphTo('groupBy', 'group_by_table', 'group_by_id');
    }
}
