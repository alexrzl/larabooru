<?php

namespace App\Models;

use Database\Factories\PostFrameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Кадр анимации (TZ_AI.md 2.2, 1.4.3). Извлекает ImageService::sliceAnimation
 * (Фаза 3 разработчика). У таблицы нет временных меток.
 */
#[Fillable(['post_id', 'frame_index', 'is_active', 'file_path', 'width', 'height'])]
class PostFrame extends Model
{
    /** @use HasFactory<PostFrameFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frame_index' => 'integer',
            'is_active' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
