<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Database\Factories\TagSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Подписка на теги (TZ_AI.md 2.1, TZ_DEVELOPER.md Фаза 5).
 * `cached_post_ids` — jsonb-кэш подходящих постов (обновляет job).
 */
#[Fillable(['user_id', 'name', 'tag_query', 'cached_post_ids', 'is_visible_on_profile'])]
class TagSubscription extends Model
{
    /** @use HasFactory<TagSubscriptionFactory> */
    use HasFactory;

    use HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cached_post_ids' => 'array',
            'is_visible_on_profile' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
