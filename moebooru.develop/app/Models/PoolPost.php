<?php

namespace App\Models;

use Database\Factories\PoolPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Связь «пул — пост» с порядком (TZ_AI.md 2.6).
 *
 * Таблица `pool_post` имеет собственный `id`, поэтому это полноценная pivot-модель
 * (`$incrementing = true`), а не классическая связующая таблица.
 */
#[Fillable(['pool_id', 'post_id', 'sequence'])]
class PoolPost extends Pivot
{
    /** @use HasFactory<PoolPostFactory> */
    use HasFactory;

    protected $table = 'pool_post';

    public $incrementing = true;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
        ];
    }

    /** @return BelongsTo<Pool, $this> */
    public function pool(): BelongsTo
    {
        return $this->belongsTo(Pool::class);
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
