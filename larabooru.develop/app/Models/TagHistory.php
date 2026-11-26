<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Запись истории тега (TZ_DEVELOPER.md 4.3, ADR-0010).
 *
 * `action`: `create`, `rename`, `category`, `color`, `ambiguous`,
 * `disable`, `enable`, `delete`, `restore`, `revert`.
 * `changes` — `{field: {from, to}}`, по нему выполняется откат.
 */
#[Fillable(['tag_id', 'user_id', 'action', 'changes', 'created_at'])]
class TagHistory extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tag, $this> */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
