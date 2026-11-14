<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Database\Factories\DmailThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Тема личных сообщений (TZ_AI.md 2.8). Append-only: только `created_at`.
 */
#[Fillable(['subject', 'creator_id'])]
class DmailThread extends Model
{
    /** @use HasFactory<DmailThreadFactory> */
    use HasFactory, HasPublicUlid;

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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /** @return HasMany<Dmail, $this> */
    public function dmails(): HasMany
    {
        return $this->hasMany(Dmail::class, 'thread_id');
    }
}
