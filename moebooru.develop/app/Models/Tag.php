<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Тег (TZ_DEVELOPER.md 4.3, 6.2; формат имён — ADR-0010).
 * Имена в БД — нижний регистр, разделитель слов `_` (например `cat_ears`).
 */
#[Fillable([
    'name', 'slug', 'category', 'post_count', 'safe_post_count',
    'cached_related', 'cached_related_expires_at', 'is_ambiguous',
])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    public const CATEGORY_GENERAL = 'general';

    public const CATEGORY_ARTIST = 'artist';

    public const CATEGORY_COPYRIGHT = 'copyright';

    public const CATEGORY_CHARACTER = 'character';

    public const CATEGORY_META = 'meta';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'post_count' => 'integer',
            'safe_post_count' => 'integer',
            'cached_related' => 'array',
            'cached_related_expires_at' => 'datetime',
            'is_ambiguous' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Post, $this> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_tag');
    }

    /**
     * Фильтр по категории тега (general|artist|copyright|character|meta).
     *
     * @param  Builder<Tag>  $query
     * @return Builder<Tag>
     */
    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /**
     * Поиск тегов по `search_vector` (TZ_DEVELOPER.md 4.4, Фаза 4).
     * TODO: реализация разработчиком — поиск идёт через `tsvector` и триггер
     * `update_tag_search_vector()`; поиск вне зоны AI (границы TZ_AI.md).
     *
     * @see docs/pseudocode/Tag/search.md
     *
     * @param  Builder<Tag>  $query
     * @return Builder<Tag>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query;
    }
}
