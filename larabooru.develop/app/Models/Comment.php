<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\SanitizesHtml;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Комментарий к посту (TZ_AI.md 2.5). Append-only: только `created_at`.
 * `search_vector` — `tsvector`, не кастится (триггер, Фаза 4).
 *
 * @property Carbon|null $created_at
 * @property Carbon|null $edited_at
 */
#[Fillable(['post_id', 'parent_id', 'user_id', 'body', 'ip_addr', 'is_spam', 'edited_at'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasPublicUlid, SanitizesHtml;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_spam' => 'boolean',
            'created_at' => 'datetime',
            'edited_at' => 'datetime',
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

    /** @return BelongsTo<Comment, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Comment, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<CommentFragment, $this> */
    public function fragments(): HasMany
    {
        return $this->hasMany(CommentFragment::class);
    }

    /**
     * Поля, которые санитизируются при записи (TZ_DEVELOPER.md 9.1).
     *
     * @return list<string>
     */
    protected function htmlAttributes(): array
    {
        return ['body'];
    }
}
