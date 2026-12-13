<?php

namespace App\Models;

use App\Casts\PostgresArray;
use App\Models\Concerns\HasPublicUlid;
use App\Observers\PostObserver;
use App\Support\Media\MediaSettings;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Imagick;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Пост — эталонная модель (TZ_DEVELOPER.md 4.2, docs/ai-phase-03.md).
 *
 * `tags_array`/`tags_string` заполняют `UpdatePostTagsAction` (пользовательские
 * правки) и `App\Support\Tags\PostTagArrays` (массовые пути: переименование,
 * алиасы, импликации); прямая правка в обход этих точек запрещена (6.2, ADR-0010);
 * `search_vector` — `tsvector`, не кастится (заполняется триггером на Фазе 4).
 *
 * @property list<string>|null $tags_array
 * @property string|null $tags_string
 */
#[ObservedBy([PostObserver::class])]
#[Fillable([
    'user_id', 'source', 'md5', 'file_ext', 'file_size', 'width', 'height',
    'rating', 'status', 'visibility', 'parent_id', 'has_children', 'score', 'favorites_count',
    'is_warehoused', 'tags_string', 'tags_array', 'frames_count',
])]
class Post extends Model implements HasMedia
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasPublicUlid, InteractsWithMedia, SoftDeletes;

    public const RATING_SAFE = 'safe';

    public const RATING_QUESTIONABLE = 'questionable';

    public const RATING_EXPLICIT = 'explicit';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FLAGGED = 'flagged';

    public const STATUS_DELETED = 'deleted';

    /**
     * Обработка загрузки не удалась после всех ретраев (A2 ревью 2026-12-12,
     * ADR-0026): `md5` освобождён, в лентах/поиске пост не участвует.
     */
    public const STATUS_FAILED = 'failed';

    /**
     * Видимость поста (ADR-0020).
     */
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_UNLISTED = 'unlisted';

    public const VISIBILITY_PRIVATE = 'private';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags_array' => PostgresArray::class,
            'has_children' => 'boolean',
            'is_warehoused' => 'boolean',
            'score' => 'integer',
            'favorites_count' => 'integer',
            'downloads_count' => 'integer',
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'frames_count' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Post, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Post, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<PostFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(PostFile::class);
    }

    /** @return HasMany<PostVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(PostVote::class);
    }

    /** @return HasMany<Favorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag');
    }

    /** @return HasMany<FlaggedPostDetail, $this> */
    public function flaggedDetails(): HasMany
    {
        return $this->hasMany(FlaggedPostDetail::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return HasMany<PostTagHistory, $this> */
    public function tagHistories(): HasMany
    {
        return $this->hasMany(PostTagHistory::class)->latest('created_at');
    }

    /** @return BelongsToMany<Pool, $this, PoolPost, 'pivot'> */
    public function pools(): BelongsToMany
    {
        return $this->belongsToMany(Pool::class, 'pool_post')
            ->using(PoolPost::class)
            ->withPivot('sequence');
    }

    /**
     * Только активные посты (TZ_DEVELOPER.md 4.2, статус `active`).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Посты, отправленные на модерацию (`flagged`).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeFlagged(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FLAGGED);
    }

    /**
     * Посты, ожидающие обработки (`pending`).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Только посты, попадающие в листинги/поиск (ADR-0020): `unlisted` исключается.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_PUBLIC);
    }

    /**
     * Гостю показываем только `safe`-посты (согласовано 2026-11-28).
     *
     * Авторизованным ограничение не применяется. Это запросный эквивалент
     * правила в `PostPolicy::view()` — используйте вместе с `active()`/`listed()`.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeGuestSafe(Builder $query, ?User $user): Builder
    {
        if ($user !== null) {
            return $query;
        }

        return $query->where('rating', self::RATING_SAFE);
    }

    /**
     * Посты, которые видит зритель — запросный эквивалент `PostPolicy::view()`
     * (Д3/С10 пост-ревью 2026-11-23): неактивные и чужие приватные посты скрыты,
     * стафф видит всё. Нужен там, где политика не применяется к каждой строке —
     * состав пулов и под-ресурсы (комментарии, заметки).
     *
     * При изменении правил видимости правьте и политику, и этот скоуп.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user !== null && $user->hasAnyRole(['moderator', 'admin'])) {
            return $query;
        }

        return $query
            ->guestSafe($user)
            ->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $inner) use ($user): void {
                $inner->where('visibility', '!=', self::VISIBILITY_PRIVATE);

                if ($user !== null) {
                    $inner->orWhere('user_id', $user->getKey());
                }
            });
    }

    /**
     * Связи для карточек и лент (B14/B17, волна 4).
     *
     * `PostResource` строит media-URL через `MediaUrl`, а `is_favorited` — через
     * `favorites`: без предзагрузки это давало 1–3 запроса **на каждый пост**
     * (на ленте из 40 постов — до 120 лишних запросов). Избранное грузим только
     * для зрителя и только его записи.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeWithCardRelations(Builder $query, ?User $user): Builder
    {
        $query->with('files');

        if ($user !== null) {
            $query->with(['favorites' => static function (HasMany $relation) use ($user): void {
                $relation->getQuery()->where('user_id', $user->getKey());
            }]);
        }

        return $query;
    }

    /**
     * Коллекции медиа (ADR-0019): оригинал (один файл) и кадры анимаций.
     */
    public function registerMediaCollections(): void
    {
        $disk = (string) config('media.disk', 'media');

        $this->addMediaCollection('original')->useDisk($disk)->singleFile();
        $this->addMediaCollection('frames')->useDisk($disk);
    }

    /**
     * Конверсии (ADR-0019): превью 400×400 и сэмпл 1500×1500 в WebP.
     *
     * Превью было 200×200: в сетке карточка ~200 CSS-px, на HiDPI браузер
     * растягивал его вдвое — отсюда «мыло». 400 px покрывает ячейку при DPR 2.
     *
     * `nonQueued()` — конверсии генерируются синхронно в ProcessUploadedPostJob,
     * чтобы строки `post_files` писались после появления файлов.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        // Анимированные GIF/WebP: производные генерирует ImageService (статичное
        // превью из первого кадра + анимированный sample с лимитами). Конверсии
        // Media Library для анимаций делают наоборот (превью анимированное, 6 МБ,
        // sample статичный), а сама конвертация 64 кадров на 2 ГБ RAM падает по OOM.
        if ($media !== null && $this->isAnimatedMedia($media)) {
            return;
        }

        // Размер и пропорции превью задаются в админке (`/settings` → «Медиа»).
        $previewSize = MediaSettings::previewSize();
        $preview = $this->addMediaConversion('preview')->nonQueued();

        // Квадрат — обрезка по центру, иначе вписываем в квадрат с сохранением
        // пропорций (Fit::Max), чтобы большая сторона не превышала размер.
        $preview->fit(
            MediaSettings::previewSquare() ? Fit::Crop : Fit::Max,
            $previewSize,
            $previewSize,
        );

        $preview->format('webp');
        $preview->quality(90);

        $sample = $this->addMediaConversion('sample')->nonQueued();
        $sample->width(1500);
        $sample->height(1500);
        $sample->format('webp');
        $sample->quality(85);
    }

    /**
     * Анимированный ли источник (GIF/WebP с более чем одним кадром).
     *
     * Проверка идёт по файлу Media Library: отдельного признака в `posts` нет,
     * а `frames_count` заполняется уже после конверсий.
     */
    private function isAnimatedMedia(Media $media): bool
    {
        $path = (string) $media->getPath();

        if ($path === '' || ! is_file($path)) {
            return false;
        }

        try {
            $image = new Imagick($path);
            $animated = $image->getNumberImages() > 1;
            $image->clear();

            return $animated;
        } catch (Throwable) {
            return false;
        }
    }
}
