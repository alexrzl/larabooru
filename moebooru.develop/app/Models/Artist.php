<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Database\Factories\ArtistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Художник (TZ_AI.md 2.4, docs/ai-phase-03.md).
 *
 * `alias_id` — объединённый (целевой) художник, `group_id` — группа (self-связи);
 * объединение выполняет `MergeArtistsAction` (Фаза 6).
 */
#[Fillable(['name', 'alias_id', 'group_id', 'updater_id'])]
class Artist extends Model
{
    /** @use HasFactory<ArtistFactory> */
    use HasFactory, HasPublicUlid;

    /** @return BelongsTo<Artist, $this> */
    public function alias(): BelongsTo
    {
        return $this->belongsTo(self::class, 'alias_id');
    }

    /** @return BelongsTo<Artist, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(self::class, 'group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updater_id');
    }

    /** @return HasMany<ArtistUrl, $this> */
    public function urls(): HasMany
    {
        return $this->hasMany(ArtistUrl::class);
    }
}
