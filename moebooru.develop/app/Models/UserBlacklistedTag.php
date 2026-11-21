<?php

namespace App\Models;

use App\Casts\PostgresArray;
use Database\Factories\UserBlacklistedTagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Чёрный список тегов пользователя (TZ_AI.md 2.1).
 * `tags` — нативный `text[]` PostgreSQL, читается/пишется кастом `PostgresArray`.
 *
 * @property list<string>|null $tags
 * @property int $user_id
 */
#[Fillable(['user_id', 'tags'])]
class UserBlacklistedTag extends Model
{
    /** @use HasFactory<UserBlacklistedTagFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => PostgresArray::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
