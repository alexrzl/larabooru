<?php

namespace App\Models;

use Database\Factories\FlaggedPostDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Жалоба на пост и её разбор (TZ_AI.md 2.2, TZ_DEVELOPER.md 6.5).
 * Append-only: только `created_at`.
 *
 * @property int $id
 * @property int $post_id
 * @property int $user_id
 * @property string|null $reason
 * @property bool $is_resolved
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 */
#[Fillable(['post_id', 'user_id', 'reason', 'is_resolved', 'resolved_by', 'resolved_at', 'created_at'])]
class FlaggedPostDetail extends Model
{
    /** @use HasFactory<FlaggedPostDetailFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
