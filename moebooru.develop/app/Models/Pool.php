<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\SanitizesHtml;
use App\Observers\PoolObserver;
use Database\Factories\PoolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Пул — серия/коллекция постов (TZ_AI.md 2.6).
 * Порядок постов задаёт `pool_post.sequence`.
 */
#[ObservedBy([PoolObserver::class])]
#[Fillable(['name', 'description', 'user_id', 'is_public', 'post_count'])]
class Pool extends Model
{
    /** @use HasFactory<PoolFactory> */
    use HasFactory, HasPublicUlid, SanitizesHtml;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'post_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Псевдоним `user()` под именем, которое объявляет `PoolResource`
     * (TZ_DEVELOPER.md 7.2: relationship `creator`). Без него `?include=creator`
     * и `with('creator')` падали на несуществующей связи.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->user();
    }

    /** @return BelongsToMany<Post, $this, PoolPost, 'pivot'> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'pool_post')
            ->using(PoolPost::class)
            ->withPivot('sequence')
            ->orderBy('pool_post.sequence');
    }

    /**
     * Поля, которые санитизируются при записи (TZ_DEVELOPER.md 9.1).
     *
     * @return list<string>
     */
    protected function htmlAttributes(): array
    {
        return ['description'];
    }
}
