<?php

namespace App\Models;

use Database\Factories\TagImplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Импликация тегов «если `predicate`, то `consequent`» (TZ_AI.md 2.3, 6.2).
 * Append-only: только `created_at`.
 */
#[Fillable(['predicate_id', 'consequent_id', 'is_pending', 'creator_id', 'reason', 'created_at'])]
class TagImplication extends Model
{
    /** @use HasFactory<TagImplicationFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_pending' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tag, $this> */
    public function predicate(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'predicate_id');
    }

    /** @return BelongsTo<Tag, $this> */
    public function consequent(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'consequent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }
}
