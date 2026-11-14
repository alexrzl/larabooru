<?php

namespace App\Models;

use Database\Factories\IpLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Журнал IP пользователя (TZ_AI.md 2.1). Append-only: только `created_at`.
 */
#[Fillable(['user_id', 'ip_addr', 'created_at'])]
class IpLog extends Model
{
    /** @use HasFactory<IpLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
