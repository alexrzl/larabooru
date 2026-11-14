<?php

namespace App\Models;

use Database\Factories\AnalyticsEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Событие аналитики (TZ_AI.md 2.11, TZ_DEVELOPER.md 4.3).
 * Append-only: только `created_at`; FK нет (аудит переживает удаление пользователя).
 */
#[Fillable(['event_type', 'user_id', 'session_hash', 'subject_type', 'subject_id', 'properties', 'ip_hash', 'created_at'])]
class AnalyticsEvent extends Model
{
    /** @use HasFactory<AnalyticsEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
