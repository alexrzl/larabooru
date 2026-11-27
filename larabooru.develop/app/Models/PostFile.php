<?php

namespace App\Models;

use Database\Factories\PostFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Артефакт поста (TZ_DEVELOPER.md 4.3, 1.4.3).
 *
 * `type`: original — исходник, preview — превью-картинка, sample — уменьшенная
 * копия (для видео — WebM-транскод), frame — кадр анимации (sliceAnimation).
 * Append-only: только `created_at`.
 */
#[Fillable(['post_id', 'type', 'disk', 'path', 'width', 'height', 'size', 'crc32', 'metadata', 'created_at'])]
class PostFile extends Model
{
    /** @use HasFactory<PostFileFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const TYPE_ORIGINAL = 'original';

    public const TYPE_PREVIEW = 'preview';

    public const TYPE_SAMPLE = 'sample';

    public const TYPE_FRAME = 'frame';

    /** JPG полного размера для PNG-оригиналов (скачивание «увеличенной версии»). */
    public const TYPE_ORIGINAL_JPG = 'original_jpg';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size' => 'integer',
            'crc32' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
