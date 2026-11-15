<?php

namespace App\Models;

use App\Support\Postgres\TsQuery;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Тег (TZ_DEVELOPER.md 4.3, 6.2; формат имён — ADR-0010).
 * Имена в БД — нижний регистр, разделитель слов `_` (например `cat_ears`).
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $category
 * @property int $post_count
 * @property int $safe_post_count
 * @property list<array{id: int, name: string, category: string, count: int}>|null $cached_related
 * @property Carbon|null $cached_related_expires_at
 * @property bool $is_ambiguous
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
     * Поиск тегов по `search_vector` + нечёткое совпадение через `pg_trgm`
     * (TZ_DEVELOPER.md 4.1, 4.4, Фаза 4).
     *
     * Словарь `simple`: имена тегов — латиница/`_`, стемминг не нужен.
     * `similarity()`/оператор `%` дают устойчивость к опечаткам
     * (GIN trgm-индекс `tags_name_trgm_gin`).
     *
     * @see docs/pseudocode/Tag/search.md
     *
     * @param  Builder<Tag>  $query
     * @return Builder<Tag>
     */
    public function scopeSearch(Builder $query, string $term, ?string $category = null): Builder
    {
        $term = mb_strtolower(trim($term));

        if ($term === '') {
            return $query->whereRaw('false');
        }

        $tsquery = TsQuery::prefix($term);

        $query->where(function (Builder $query) use ($term, $tsquery): void {
            if ($tsquery !== null) {
                $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$tsquery]);
                $query->orWhereRaw('name % ?', [$term]);
            } else {
                $query->whereRaw('name % ?', [$term]);
            }
        });

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query
            ->orderByRaw('(name = ?) DESC', [$term])
            ->orderByDesc('post_count');
    }
}
