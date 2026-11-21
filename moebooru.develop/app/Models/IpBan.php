<?php

namespace App\Models;

use Database\Factories\IpBanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Бан по IP (TZ_AI.md 2.1). Один активный бан на IP (`unique(ip_addr)`).
 *
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
#[Fillable(['ip_addr', 'reason', 'expires_at', 'banned_by', 'created_at'])]
class IpBan extends Model
{
    /** @use HasFactory<IpBanFactory> */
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
    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }
}
