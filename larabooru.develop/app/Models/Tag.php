<?php

namespace App\Models;

use App\Support\Postgres\TsQuery;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
    'cached_related', 'cached_related_expires_at', 'is_ambiguous', 'is_disabled', 'is_protected',
])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    use SoftDeletes;

    public const CATEGORY_GENERAL = 'general';

    public const CATEGORY_ARTIST = 'artist';

    public const CATEGORY_COPYRIGHT = 'copyright';

    public const CATEGORY_CHARACTER = 'character';

    public const CATEGORY_META = 'meta';

    /**
     * Порядок категорий в `posts.tags_array` (ADR-0010): general → artist →
     * copyright → character → meta, внутри категории — по алфавиту.
     *
     * @var array<string, int>
     */
    public const CANONICAL_CATEGORY_ORDER = [
        self::CATEGORY_GENERAL => 0,
        self::CATEGORY_ARTIST => 1,
        self::CATEGORY_COPYRIGHT => 2,
        self::CATEGORY_CHARACTER => 3,
        self::CATEGORY_META => 4,
    ];

    /**
     * @param  iterable<Tag>  $tags
     * @return list<string> имена в каноническом порядке
     */
    public static function sortCanonical(iterable $tags): array
    {
        $list = [];

        foreach ($tags as $tag) {
            $list[] = $tag;
        }

        usort($list, static fn (Tag $left, Tag $right): int => [
            self::CANONICAL_CATEGORY_ORDER[$left->category] ?? 9,
            $left->name,
        ] <=> [
            self::CANONICAL_CATEGORY_ORDER[$right->category] ?? 9,
            $right->name,
        ]);

        return array_map(static fn (Tag $tag): string => $tag->name, $list);
    }

    /**
     * Слаг, уникальный в таблице `tags` (суффикс `-2`, `-3`, … при занятом).
     */
    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base === '' ? 'tag' : $base;
        $suffix = 2;

        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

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
