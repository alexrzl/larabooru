<?php

namespace App\Models;

use Database\Factories\TagAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Алиас тега (TZ_AI.md 2.3, TZ_DEVELOPER.md 6.2): `name` → `alias_id` (целевой тег).
 * Пользователи предлагают алиасы (`is_pending`), модераторы подтверждают.
 * Append-only: только `created_at`.
 */
#[Fillable(['name', 'alias_id', 'is_pending', 'creator_id', 'reason', 'created_at'])]
class TagAlias extends Model
{
    /** @use HasFactory<TagAliasFactory> */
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
    public function alias(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'alias_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }
}
