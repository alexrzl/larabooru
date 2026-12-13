<?php

namespace Database\Seeders;

use App\Jobs\ProcessUploadedPostJob;
use App\Models\Comment;
use App\Models\Favorite;
use App\Models\Pool;
use App\Models\Post;
use App\Models\PostVote;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Тестовые данные для локальной разработки (docs/ai-phase-04.md 4.2).
 *
 * По умолчанию посты создаются с метаданными и строками `post_files` (быстро).
 * Режим с реальными файлами включается переменной окружения `SEED_WITH_MEDIA=true`
 * (или свойством `$withMedia`): генерируются картинки и прогоняется штатный
 * `ProcessUploadedPostJob` (Imagick-конверсии, `post_files`, кадры).
 *
 * ⚠️ Dev-сидер: повторный запуск добавляет новые данные (кроме тегов — они идемпотентны).
 */
class TestDataSeeder extends Seeder
{
    public int $users = 10;

    public int $posts = 50;

    public int $tags = 20;

    public int $pools = 5;

    public bool $withMedia = false;

    /** @var list<string> */
    private const CATEGORY_ORDER = [
        Tag::CATEGORY_GENERAL,
        Tag::CATEGORY_ARTIST,
        Tag::CATEGORY_COPYRIGHT,
        Tag::CATEGORY_CHARACTER,
        Tag::CATEGORY_META,
    ];

    public function run(): void
    {
        $this->withMedia = $this->withMedia || (bool) config('seeding.with_media');

        $users = $this->seedUsers();
        $tags = $this->seedTags();

        $this->command?->info(sprintf(
            'TestDataSeeder: пользователей %d, тегов %d, постов %d, пулов %d%s',
            $users->count(),
            $tags->count(),
            $this->posts,
            $this->pools,
            $this->withMedia ? ' (с медиа)' : '',
        ));

        $posts = $this->seedPosts($users, $tags);
        $this->seedPools($users, $posts);
        $this->seedInteractions($users, $posts);

        $this->command?->info('TestDataSeeder: готово.');
    }

    /**
     * @return Collection<int, User>
     */
    private function seedUsers(): Collection
    {
        /** @var Collection<int, User> $users */
        $users = User::factory()->count($this->users)->create();

        $users->each(function (User $user, int $index): void {
            $user->assignRole(match (true) {
                $index === 0 => 'admin',
                $index <= 2 => 'moderator',
                default => 'user',
            });
        });

        return $users;
    }

    /**
     * @return Collection<int, Tag>
     */
    private function seedTags(): Collection
    {
        $this->call(TagCategorySeeder::class);

        $existing = Tag::query()->get();

        $missing = max(0, $this->tags - $existing->count());

        if ($missing > 0) {
            Tag::factory()->count($missing)->create()->each(function (Tag $tag, int $index): void {
                $tag->update(['category' => self::CATEGORY_ORDER[$index % count(self::CATEGORY_ORDER)]]);
            });
        }

        return Tag::query()->limit($this->tags)->get();
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Tag>  $tags
     * @return Collection<int, Post>
     */
    private function seedPosts(Collection $users, Collection $tags): Collection
    {
        $posts = new Collection;

        for ($index = 0; $index < $this->posts; $index++) {
            $postTags = $this->pickTags($tags);
            $isVideo = ! $this->withMedia && $index % 10 === 9;

            $factory = Post::factory()
                ->when($isVideo, fn ($factory) => $factory->withVideo())
                ->when(! $isVideo, fn ($factory) => $factory->withFiles())
                ->state([
                    'user_id' => $users->random()->id,
                    'status' => match (true) {
                        $index % 17 === 16 => Post::STATUS_FLAGGED,
                        $index % 13 === 12 => Post::STATUS_PENDING,
                        default => Post::STATUS_ACTIVE,
                    },
                    'visibility' => match (true) {
                        $index % 19 === 18 => Post::VISIBILITY_PRIVATE,
                        $index % 11 === 10 => Post::VISIBILITY_UNLISTED,
                        default => Post::VISIBILITY_PUBLIC,
                    },
                    'rating' => [Post::RATING_SAFE, Post::RATING_QUESTIONABLE, Post::RATING_EXPLICIT][$index % 3],
                ]);

            $post = $factory->create();

            $this->attachTags($post, $postTags);

            if ($this->withMedia) {
                $this->processMedia($post, $postTags);
            }

            $posts->push($post->refresh());
        }

        return $posts;
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Post>  $posts
     */
    private function seedPools(Collection $users, Collection $posts): void
    {
        for ($index = 0; $index < $this->pools; $index++) {
            $pool = Pool::factory()->create([
                'user_id' => $users->random()->id,
                'is_public' => $index % 3 !== 2,
            ]);

            $sequence = 1;

            foreach ($posts->random(min(8, $posts->count())) as $post) {
                $pool->posts()->syncWithoutDetaching([$post->id => ['sequence' => $sequence++]]);
            }

            $pool->update(['post_count' => $pool->posts()->count()]);
        }
    }

    /**
     * Комментарии, голоса и избранное (TZ_DEVELOPER.md 6.1).
     *
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Post>  $posts
     */
    private function seedInteractions(Collection $users, Collection $posts): void
    {
        $first = true;

        foreach ($posts as $post) {
            // Первый пост всегда получает хотя бы одну интеракцию: иначе демо-данные
            // (и тест сидера) могли случайно остаться без комментариев/избранного.
            $commentCount = $first ? max(1, random_int(0, 2)) : random_int(0, 2);

            for ($i = 0; $i < $commentCount; $i++) {
                Comment::factory()->create([
                    'post_id' => $post->id,
                    'user_id' => $users->random()->id,
                ]);
            }

            $favoriteCount = $first ? max(1, random_int(0, 4)) : random_int(0, 4);

            foreach ($users->random(min($users->count(), $favoriteCount)) as $user) {
                Favorite::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);
                PostVote::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);
            }

            $first = false;

            $post->update([
                'favorites_count' => $post->favorites()->count(),
                'score' => (int) $post->votes()->sum('score'),
            ]);
        }
    }

    /**
     * @param  Collection<int, Tag>  $tags
     * @return Collection<int, Tag>
     */
    private function pickTags(Collection $tags): Collection
    {
        if ($tags->isEmpty()) {
            return new Collection;
        }

        return $tags->random(min($tags->count(), random_int(1, 5)))->values();
    }

    /**
     * @param  Collection<int, Tag>  $postTags
     */
    private function attachTags(Post $post, Collection $postTags): void
    {
        if ($postTags->isEmpty()) {
            return;
        }

        $post->tags()->syncWithoutDetaching($postTags->pluck('id')->all());

        $sorted = $postTags
            ->sortBy(fn (Tag $tag): string => array_search($tag->category, self::CATEGORY_ORDER, true).'-'.$tag->name)
            ->pluck('name')
            ->values();

        // Формат по ADR-0010; в обычном потоке это делает UpdatePostTagsAction (Фаза 6).
        $post->update([
            'tags_array' => $sorted->all(),
            'tags_string' => $sorted->implode(' '),
        ]);

        Tag::query()->whereIn('id', $postTags->pluck('id'))->each(function (Tag $tag): void {
            $tag->increment('post_count');
            $tag->increment('safe_post_count');
        });
    }

    /**
     * Реальная обработка: картинка → временный файл на диске `media` → штатный job.
     *
     * @param  Collection<int, Tag>  $postTags
     */
    private function processMedia(Post $post, Collection $postTags): void
    {
        $disk = Storage::disk((string) config('media.disk', 'media'));
        $disk->makeDirectory('tmp');

        $relative = 'tmp/seed-'.Str::uuid().'.png';
        $absolute = $disk->path($relative);

        app(ImageManager::class)
            ->createImage(640, 480)
            ->fill(sprintf('#%06x', random_int(0, 0xFFFFFF)))
            ->encodeUsingFormat(Format::PNG)
            ->save($absolute);

        $post->forceFill(['tags_array' => [], 'tags_string' => ''])->save();

        /** @var list<string> $names */
        $names = $postTags->pluck('name')->map(fn ($name): string => (string) $name)->values()->all();

        ProcessUploadedPostJob::dispatchSync($post->id, $relative, $names);
    }
}
