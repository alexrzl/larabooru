<?php

namespace App\Models;

use App\Casts\PostgresArray;
use Database\Factories\PostTagHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * История изменения тегов поста (TZ_AI.md 2.2). Append-only: только `created_at`.
 * Заполняет `UpdatePostTagsAction` (6.2, ADR-0010).
 */
#[Fillable(['post_id', 'user_id', 'tags_before', 'tags_after', 'created_at'])]
class PostTagHistory extends Model
{
    /** @use HasFactory<PostTagHistoryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags_before' => PostgresArray::class,
            'tags_after' => PostgresArray::class,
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
}
