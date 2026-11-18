<?php

namespace App\Models;

use Database\Factories\BanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Бан пользователя (TZ_AI.md 2.1, TZ_DEVELOPER.md 6.5). Append-only: только `created_at`.
 * `expires_at = null` — бессрочный бан.
 *
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
#[Fillable(['user_id', 'reason', 'expires_at', 'banned_by', 'created_at'])]
class Ban extends Model
{
    /** @use HasFactory<BanFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }
}
