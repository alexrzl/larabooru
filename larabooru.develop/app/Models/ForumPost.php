<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\SanitizesHtml;
use Database\Factories\ForumPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Сообщение форума (TZ_AI.md 2.5). Append-only: только `created_at`.
 * `parent_id` — ответ на сообщение (self-связь).
 */
#[Fillable(['topic_id', 'parent_id', 'creator_id', 'body'])]
class ForumPost extends Model
{
    /** @use HasFactory<ForumPostFactory> */
    use HasFactory, HasPublicUlid, SanitizesHtml;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ForumTopic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(ForumTopic::class, 'topic_id');
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<ForumPost, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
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
