<?php

namespace App\Models;

use App\Observers\PostVoteObserver;
use Database\Factories\PostVoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Голос за пост (TZ_AI.md 2.2, TZ_DEVELOPER.md 6.1).
 * Один голос на пост от пользователя: `unique(user_id, post_id)`.
 * `score`: +1 или -1 (важность пересчитывается в `posts.score`).
 */
#[ObservedBy([PostVoteObserver::class])]
#[Fillable(['user_id', 'post_id', 'score'])]
class PostVote extends Model
{
    /** @use HasFactory<PostVoteFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
