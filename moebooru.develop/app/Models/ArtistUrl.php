<?php

namespace App\Models;

use App\Observers\ArtistUrlObserver;
use Database\Factories\ArtistUrlFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ссылка художника (TZ_AI.md 2.4).
 * `normalized_url` заполняет UrlNormalizerService (Фаза 6) — по нему идёт дедупликация.
 * У таблицы нет временных меток.
 */
#[Fillable(['artist_id', 'url', 'normalized_url'])]
#[ObservedBy(ArtistUrlObserver::class)]
class ArtistUrl extends Model
{
    /** @use HasFactory<ArtistUrlFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Artist, $this> */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }
}
