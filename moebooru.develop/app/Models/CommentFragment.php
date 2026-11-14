<?php

namespace App\Models;

use Database\Factories\CommentFragmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Вариант текста комментария на другом языке (TZ_AI.md 2.5).
 * У таблицы нет временных меток.
 */
#[Fillable(['comment_id', 'source_lang', 'target_lang', 'body'])]
class CommentFragment extends Model
{
    /** @use HasFactory<CommentFragmentFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Comment, $this> */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }
}
