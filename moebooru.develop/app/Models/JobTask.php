<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Database\Factories\JobTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Пользовательская длительная задача с прогрессом (TZ_AI.md 2.10, TZ_DEVELOPER.md 3.2).
 *
 * Полный набор статусов в ТЗ не зафиксирован (известен `failed` — 6.5), поэтому
 * констант только две; остальные значения уточняются на Фазе 6.
 */
#[Fillable(['user_id', 'type', 'status', 'progress', 'data', 'error_message'])]
class JobTask extends Model
{
    /** @use HasFactory<JobTaskFactory> */
    use HasFactory, HasPublicUlid;

    public const STATUS_PENDING = 'pending';

    public const STATUS_FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'data' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
