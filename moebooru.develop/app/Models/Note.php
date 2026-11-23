<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\SanitizesHtml;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Заметка на изображении (TZ_AI.md 2.7, формат геометрии — 7.3 / ADR-0011).
 *
 * `geometry` — jsonb (не массив): коэффициенты 0..1, тип определяет структуру.
 * `search_vector` — `tsvector`, не кастится (триггер, Фаза 4).
 */
#[Fillable(['post_id', 'user_id', 'version', 'is_active', 'type', 'geometry', 'body'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory, HasPublicUlid, SanitizesHtml;

    public const TYPE_RECTANGLE = 'rectangle';

    public const TYPE_POINT = 'point';

    public const TYPE_POLYGON = 'polygon';

    public const TYPE_LINK = 'link';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_active' => 'boolean',
            'geometry' => 'array',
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

    /** @return HasMany<NoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(NoteVersion::class);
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
