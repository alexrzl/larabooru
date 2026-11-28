<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\SanitizesHtml;
use Database\Factories\DmailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Личное сообщение (TZ_AI.md 2.8, TZ_DEVELOPER.md 4.5).
 * Append-only: только `created_at`; `has_seen` — прочитано получателем.
 *
 * @property Carbon|null $created_at
 * @property Carbon|null $edited_at
 */
#[Fillable(['thread_id', 'from_id', 'to_id', 'body', 'has_seen', 'edited_at'])]
class Dmail extends Model
{
    /** @use HasFactory<DmailFactory> */
    use HasFactory, HasPublicUlid, SanitizesHtml;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_seen' => 'boolean',
            'created_at' => 'datetime',
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DmailThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(DmailThread::class, 'thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_id');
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
