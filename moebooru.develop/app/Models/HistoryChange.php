<?php

namespace App\Models;

use Database\Factories\HistoryChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Изменение отдельного поля в рамках истории (TZ_AI.md 2.12). Append-only.
 * `remote_id`/`previous_id` намеренно без FK — аудит не теряется.
 */
#[Fillable(['history_id', 'column_name', 'remote_id', 'table_name', 'value', 'previous_id', 'value_array', 'created_at'])]
class HistoryChange extends Model
{
    /** @use HasFactory<HistoryChangeFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_array' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<History, $this> */
    public function history(): BelongsTo
    {
        return $this->belongsTo(History::class);
    }
}
