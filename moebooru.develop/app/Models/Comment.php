<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Комментарий к посту (TZ_AI.md 2.5). Append-only: только `created_at`.
 * `search_vector` — `tsvector`, не кастится (триггер, Фаза 4).
 */
#[Fillable(['post_id', 'user_id', 'body', 'ip_addr', 'is_spam'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasPublicUlid;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_spam' => 'boolean',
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

    /** @return HasMany<CommentFragment, $this> */
    public function fragments(): HasMany
    {
        return $this->hasMany(CommentFragment::class);
    }
}
