<?php

namespace App\Models;

use Database\Factories\NoteVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Версия заметки (TZ_AI.md 2.7). Append-only: только `created_at`.
 */
#[Fillable(['note_id', 'version', 'user_id', 'geometry', 'body', 'ip_addr'])]
class NoteVersion extends Model
{
    /** @use HasFactory<NoteVersionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'geometry' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
