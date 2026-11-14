<?php

namespace App\Models;

use Database\Factories\UserSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Настройки пользователя (TZ_AI.md 2.1, docs/ai-phase-03.md).
 * Дефолты заданы в миграции (как в оригинальном Moebooru).
 */
#[Fillable(['user_id', 'per_page', 'default_image_size', 'show_samples', 'hide_ads', 'receive_dmails', 'comment_filter'])]
class UserSetting extends Model
{
    /** @use HasFactory<UserSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'per_page' => 'integer',
            'show_samples' => 'boolean',
            'hide_ads' => 'boolean',
            'receive_dmails' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
