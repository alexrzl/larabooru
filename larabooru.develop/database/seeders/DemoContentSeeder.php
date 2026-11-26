<?php

namespace Database\Seeders;

use App\Jobs\AggregateDailyAnalyticsJob;
use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\Favorite;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostVote;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\TagSubscription;
use App\Models\User;
use App\Models\UserBlacklistedTag;
use App\Models\UserProfile;
use App\Models\UserSetting;
use GdImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Демо-«рыба» стенда: связный набор данных для проверки учёток и контента.
 *
 * Аккаунты (6 героев из `DemoUsersSeeder`) → часть из них **авторы**
 * (владельцы постов и записи в реестре художников) → их посты с тегами
 * и реальными файлами на диске `media` → комментарии, голоса, избранное,
 * форум, пулы, личные сообщения, заметки, алиасы/импликации, подписки.
 *
 * Запуск: `php artisan db:seed --class=DemoContentSeeder --force`.
 * Повторный запуск безопасен: наличие демо-постов (`source` с доменом
 * `demo.larabooru.local`) отменяет повторное заполнение.
 *
 * Модели используют атрибут `#[Fillable]` со строгим списком, а демо-данные
 * задают служебные поля (`score`, счётчики, `created_at`, `slug` тега),
 * поэтому записи создаются через `forceFill()` в `make()`/`firstOrMake()`.
 */
class DemoContentSeeder extends Seeder
{
    private const SOURCE_HOST = 'https://demo.larabooru.local/';

    /**
     * Безопасный `imagecolorallocate`: каналы зажимаются в 0…255, а `false`
     * (палитра переполнена) превращается в исключение — иначе в GD уходил `false`,
     * и PHPStan уровня 7 корректно ругался на типы аргументов.
     */
    private function allocateColor(GdImage $image, int $red, int $green, int $blue): int
    {
        $color = imagecolorallocate(
            $image,
            max(0, min(255, $red)),
            max(0, min(255, $green)),
            max(0, min(255, $blue)),
        );

        if ($color === false) {
            throw new RuntimeException('Не удалось выделить цвет в GD.');
        }

        return $color;
    }

    /**
     * Авторы: кто владеет постами и заведён в реестре художников.
     *
     * @var array<string, array{artist: string, color: array{int, int, int}}>
     */
    private const AUTHORS = [
        'raziel@example.com' => ['artist' => 'Raziel', 'color' => [37, 99, 235]],
        'catherine@example.com' => ['artist' => 'Catherine', 'color' => [190, 24, 93]],
        'moebius@example.com' => ['artist' => 'Moebius', 'color' => [5, 150, 105]],
        'vorador@example.com' => ['artist' => 'Vorador', 'color' => [124, 58, 237]],
    ];

    /** @var list<string> */
    private const GENERAL_TAGS = ['1girl', 'solo', 'scenery', 'autumn', 'city', 'night', 'portrait', 'mecha'];

    /** @var list<string> */
    private const COMMENT_BODIES = [
        'Отличная работа, особенно свет.',
        'Сохранил в избранное — очень атмосферно.',
        'А какой софт использовался?',
        'Композиция супер, но фон немного шумный.',
        'Спасибо за ссылку на источник!',
        'Похоже на раннюю серию, но детализация выше.',
        'Цвета просто огонь.',
    ];

    /** @var list<string> */
    private const FORUM_REPLIES = [
        'Поддерживаю предложение, давно пора.',
        'А как это будет работать для старых постов?',
        'Можно пример запроса?',
        'Сделал у себя так — работает.',
        'Нужно ещё обсудить лимиты.',
        'Спасибо, что подняли тему.',
    ];

    public function run(): void
    {
        if (Post::query()->where('source', 'like', self::SOURCE_HOST.'%')->exists()) {
            $this->command?->warn('Демо-контент уже создан — повторный запуск пропущен.');

            return;
        }

        DB::transaction(fn () => $this->seedAll());
    }

    private function seedAll(): void
    {
        $this->call(RoleAndPermissionSeeder::class);
        $this->call(DemoUsersSeeder::class);

        /** @var Collection<string, User> $users */
        $users = User::query()
            ->whereIn('email', array_merge(array_keys(self::AUTHORS), ['kain@example.com', 'janos@example.com']))
            ->get()
            ->keyBy('email');

        $this->seedAccountSettings($users);
        $this->seedArtists($users);

        /** @var array<string, list<Post>> $postsByAuthor */
        $postsByAuthor = [];

        foreach (self::AUTHORS as $email => $config) {
            $author = $users->get($email);

            if ($author === null) {
                continue;
            }

            for ($index = 0; $index < 6; $index++) {
                $postsByAuthor[$email][] = $this->createPost(
                    $author,
                    $config['artist'],
                    $config['color'],
                    $index,
                );
            }
        }

        $allPosts = collect($postsByAuthor)->flatten(1)->values();

        // Видео-пост: реальный MP4 из фикстур E2E + кадр-превью и WebM-сэмпл (ffmpeg).
        $video = $this->createVideoPost($users->get('vorador@example.com'));

        if ($video !== null) {
            $allPosts->push($video);
        }

        $this->createParentAndChild($allPosts);
        $this->seedComments($allPosts, $users);
        $this->seedVotesAndFavorites($allPosts, $users);
        $this->seedForum($users);
        $this->seedPools($allPosts, $users);
        $this->seedDmails($users);
        $this->seedNotes($allPosts, $users);
        $this->seedTagRelations($users);
        $this->seedAvatars($users);
        $this->seedFlagsAndModeration($allPosts, $users);
        $this->seedAdminExtras($users);
        $this->refreshCounters($allPosts);

        $this->command?->info(sprintf(
            'Демо-контент: %d постов, %d комментариев, %d пулов, %d тем форума, %d сообщений.',
            $allPosts->count(),
            Comment::query()->count(),
            Pool::query()->count(),
            ForumTopic::query()->count(),
            Dmail::query()->count(),
        ));
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $attributes
     * @return T
     */
    private function make(string $class, array $attributes): Model
    {
        /** @var T $model */
        $model = new $class;
        $model->forceFill($attributes)->save();

        return $model;
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $values
     * @return T
     */
    private function firstOrMake(string $class, array $keys, array $values = []): Model
    {
        /** @var T|null $existing */
        $existing = $class::query()->where($keys)->first();

        if ($existing !== null) {
            return $existing;
        }

        return $this->make($class, array_merge($keys, $values));
    }

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedAccountSettings($users): void
    {
        foreach ($users as $user) {
            $this->firstOrMake(UserProfile::class, ['user_id' => $user->id], [
                'bio' => "Демо-профиль: {$user->name}",
                'avatar_path' => null,
            ]);

            $this->firstOrMake(UserSetting::class, ['user_id' => $user->id], [
                'per_page' => $user->email === 'raziel@example.com' ? 50 : 20,
            ]);
        }
    }

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedArtists($users): void
    {
        foreach (self::AUTHORS as $email => $config) {
            $author = $users->get($email);

            /** @var Artist $artist */
            $artist = $this->firstOrMake(Artist::class, ['name' => $config['artist']], [
                'updater_id' => $author?->id,
            ]);

            $this->firstOrMake(ArtistUrl::class, [
                'artist_id' => $artist->id,
                'url' => self::SOURCE_HOST.strtolower($config['artist']),
            ], ['normalized_url' => null]);
        }
    }

    /**
     * @param  array{int, int, int}  $color
     */
    private function createPost(User $author, string $artistName, array $color, int $index): Post
    {
        $general = self::GENERAL_TAGS;
        $offset = crc32($author->handle.$index) % count($general);
        $picked = [$general[$offset], $general[($offset + 3) % count($general)]];

        $tags = array_values(array_unique(array_merge([strtolower($artistName)], $picked)));

        $ratings = [
            Post::RATING_SAFE, Post::RATING_SAFE, Post::RATING_QUESTIONABLE,
            Post::RATING_SAFE, Post::RATING_EXPLICIT, Post::RATING_SAFE,
        ];
        $visibility = $index === 3 ? Post::VISIBILITY_UNLISTED : Post::VISIBILITY_PUBLIC;

        if ($author->email === 'catherine@example.com' && $index === 5) {
            $visibility = Post::VISIBILITY_PRIVATE;
        }

        $status = $index === 4 ? Post::STATUS_PENDING : Post::STATUS_ACTIVE;

        $createdAt = Carbon::now()->subDays(30 - ($index * 2))->subHours($index * 3);
        $md5 = md5("demo-{$author->handle}-{$index}");

        /** @var Post $post */
        $post = $this->make(Post::class, [
            'user_id' => $author->id,
            'source' => self::SOURCE_HOST.$author->handle.'/'.($index + 1),
            'md5' => $md5,
            'file_ext' => 'jpg',
            'file_size' => 0,
            'width' => 1280,
            'height' => 720,
            'rating' => $ratings[$index % count($ratings)],
            'status' => $status,
            'visibility' => $visibility,
            'parent_id' => null,
            'has_children' => false,
            'score' => 0,
            'favorites_count' => 0,
            'is_warehoused' => false,
            'tags_array' => $tags,
            'tags_string' => implode(' ', $tags),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->attachMedia($post, $color, "{$artistName} #".($index + 1));

        return $post;
    }

    /**
     * Реальные файлы на диске `media` + записи `post_files` (оригинал,
     * превью, сэмпл). Изображение — градиент с подписью, без внешних ассетов.
     *
     * @param  array{int, int, int}  $color
     */
    private function attachMedia(Post $post, array $color, string $caption): void
    {
        $disk = Storage::disk((string) config('media.disk', 'media'));
        $base = (string) $post->md5;
        $moment = $post->created_at ?? Carbon::now();

        $files = [
            [PostFile::TYPE_ORIGINAL, sprintf('originals/%s/%s/%s.jpg', $moment->format('Y'), $moment->format('m'), $base), 1280, 720],
            [PostFile::TYPE_PREVIEW, "previews/{$base}/{$base}-preview.jpg", 480, 270],
            [PostFile::TYPE_SAMPLE, "samples/{$base}/{$base}-sample.jpg", 960, 540],
        ];

        foreach ($files as [$type, $path, $width, $height]) {
            $image = imagecreatetruecolor($width, $height);

            for ($y = 0; $y < $height; $y++) {
                $ratio = $y / max(1, $height - 1);
                $line = $this->allocateColor(
                    $image,
                    (int) ($color[0] * (1 - $ratio) + 24 * $ratio),
                    (int) ($color[1] * (1 - $ratio) + 24 * $ratio),
                    (int) ($color[2] * (1 - $ratio) + 24 * $ratio),
                );
                imageline($image, 0, $y, $width, $y, $line);
            }

            $white = $this->allocateColor($image, 250, 250, 250);
            imagestring($image, 5, 24, 24, $caption, $white);
            imagestring($image, 3, 24, $height - 40, 'Larabooru demo', $white);

            $absolute = $disk->path($path);
            @mkdir(dirname($absolute), 0755, true);
            imagejpeg($image, $absolute, 85);
            imagedestroy($image);

            $this->make(PostFile::class, [
                'post_id' => $post->id,
                'type' => $type,
                'disk' => 'media',
                'path' => $path,
                'width' => $width,
                'height' => $height,
                'size' => (int) (filesize($absolute) ?: 0),
                'crc32' => (int) sprintf('%u', crc32($path)),
                'metadata' => null,
                'created_at' => $moment,
            ]);

            if ($type === PostFile::TYPE_ORIGINAL) {
                $post->forceFill(['file_size' => (int) (filesize($absolute) ?: 0)])->save();
            }
        }
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function createParentAndChild($posts): void
    {
        $parent = $posts->first();
        $child = $posts->get(1);

        if ($parent === null || $child === null) {
            return;
        }

        $child->forceFill(['parent_id' => $parent->id])->save();
        $parent->forceFill(['has_children' => true])->save();
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @param  Collection<string, User>  $users
     */
    private function seedComments($posts, $users): void
    {
        $commenters = $users->values();

        foreach ($posts as $postIndex => $post) {
            $count = 2 + ($postIndex % 3);

            for ($i = 0; $i < $count; $i++) {
                $commenter = $commenters[($postIndex + $i + 1) % $commenters->count()];

                if ($commenter->id === $post->user_id) {
                    continue;
                }

                $this->make(Comment::class, [
                    'post_id' => $post->id,
                    'user_id' => $commenter->id,
                    'body' => self::COMMENT_BODIES[($postIndex + $i) % count(self::COMMENT_BODIES)],
                    'ip_addr' => '127.0.0.1',
                    'is_spam' => false,
                    'created_at' => ($post->created_at ?? Carbon::now())->copy()->addHours($i + 1),
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @param  Collection<string, User>  $users
     */
    private function seedVotesAndFavorites($posts, $users): void
    {
        $voters = $users->values();

        foreach ($posts as $postIndex => $post) {
            $voteCount = ($postIndex % 4) + 1;

            for ($i = 0; $i < $voteCount; $i++) {
                $voter = $voters[($postIndex * 2 + $i) % $voters->count()];

                if ($voter->id === $post->user_id) {
                    continue;
                }

                $this->firstOrMake(PostVote::class, [
                    'user_id' => $voter->id,
                    'post_id' => $post->id,
                ], ['score' => $i % 3 === 0 ? -1 : 1]);
            }

            $favoriteCount = $postIndex % 3;

            for ($i = 0; $i < $favoriteCount; $i++) {
                $fan = $voters[($postIndex + $i + 2) % $voters->count()];

                $this->firstOrMake(Favorite::class, [
                    'user_id' => $fan->id,
                    'post_id' => $post->id,
                ]);
            }
        }
    }

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedForum($users): void
    {
        $topics = [
            ['title' => 'Правила раздела', 'creator' => 'raziel@example.com', 'sticky' => true, 'locked' => true, 'body' => 'Коротко: уважайте авторов, указывайте источники и не дублируйте посты.'],
            ['title' => 'Предложения по тегам', 'creator' => 'raziel@example.com', 'sticky' => true, 'locked' => false, 'body' => 'Каких тегов не хватает? Пишите с примерами постов.'],
            ['title' => 'Баги после обновления', 'creator' => 'catherine@example.com', 'sticky' => false, 'locked' => false, 'body' => 'Собрала список проблем: медленная загрузка превью и сортировка по избранному.'],
            ['title' => 'Осенняя коллекция: обсуждение', 'creator' => 'moebius@example.com', 'sticky' => false, 'locked' => false, 'body' => 'Предлагаю собрать сезонную подборку — какие работы берём?'],
        ];

        foreach ($topics as $topicIndex => $data) {
            $creator = $users->get($data['creator']);
            $createdAt = Carbon::now()->subDays(20 - $topicIndex * 3);

            /** @var ForumTopic $topic */
            $topic = $this->make(ForumTopic::class, [
                'title' => $data['title'],
                'creator_id' => $creator?->id,
                'is_sticky' => $data['sticky'],
                'is_locked' => $data['locked'],
                'response_count' => 0,
                'created_at' => $createdAt,
            ]);

            $first = $this->make(ForumPost::class, [
                'topic_id' => $topic->id,
                'parent_id' => null,
                'creator_id' => $creator?->id,
                'body' => $data['body'],
                'created_at' => $createdAt,
            ]);

            for ($i = 0; $i < 2 + $topicIndex; $i++) {
                $replier = $users->values()[($topicIndex + $i + 1) % $users->count()];

                $this->make(ForumPost::class, [
                    'topic_id' => $topic->id,
                    'parent_id' => $i === 1 ? $first->id : null,
                    'creator_id' => $replier->id,
                    'body' => self::FORUM_REPLIES[($topicIndex + $i) % count(self::FORUM_REPLIES)],
                    'created_at' => $createdAt->copy()->addHours($i + 1),
                ]);
            }

            $topic->forceFill([
                'response_count' => ForumPost::query()->where('topic_id', $topic->id)->count() - 1,
            ])->save();
        }
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @param  Collection<string, User>  $users
     */
    private function seedPools($posts, $users): void
    {
        $pools = [
            ['name' => 'Осенняя коллекция', 'owner' => 'raziel@example.com', 'public' => true, 'take' => 8],
            ['name' => 'Механизмы', 'owner' => 'catherine@example.com', 'public' => true, 'take' => 6],
            ['name' => 'Архитектура', 'owner' => 'moebius@example.com', 'public' => false, 'take' => 5],
        ];

        foreach ($pools as $poolIndex => $data) {
            /** @var Pool $pool */
            $pool = $this->make(Pool::class, [
                'name' => $data['name'],
                'description' => 'Демо-подборка: '.$data['name'],
                'user_id' => $users->get($data['owner'])?->id,
                'is_public' => $data['public'],
                'post_count' => 0,
                'created_at' => Carbon::now()->subDays(10 - $poolIndex),
            ]);

            $selected = $posts->slice($poolIndex * 3, $data['take']);

            foreach ($selected->values() as $sequence => $post) {
                $pool->posts()->attach($post->id, ['sequence' => $sequence + 1]);
            }

            $pool->forceFill(['post_count' => $selected->count()])->save();
        }
    }

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedDmails($users): void
    {
        $threads = [
            ['subject' => 'По осенней подборке', 'from' => 'raziel@example.com', 'to' => 'catherine@example.com', 'body' => 'Добавил твои работы в пул, посмотри порядок.'],
            ['subject' => 'Вопрос по тегу', 'from' => 'catherine@example.com', 'to' => 'raziel@example.com', 'body' => 'Можно ли объединить теги scenery и landscape?'],
            ['subject' => 'Ссылка на источник', 'from' => 'moebius@example.com', 'to' => 'vorador@example.com', 'body' => 'Нашёл оригинал, прикрепил ссылку к посту.'],
        ];

        foreach ($threads as $threadIndex => $data) {
            $from = $users->get($data['from']);
            $to = $users->get($data['to']);
            $createdAt = Carbon::now()->subDays(7 - $threadIndex);

            /** @var DmailThread $thread */
            $thread = $this->make(DmailThread::class, [
                'subject' => $data['subject'],
                'creator_id' => $from?->id,
                'created_at' => $createdAt,
            ]);

            $this->make(Dmail::class, [
                'thread_id' => $thread->id,
                'from_id' => $from?->id,
                'to_id' => $to?->id,
                'body' => $data['body'],
                'has_seen' => false,
                'created_at' => $createdAt,
            ]);

            $this->make(Dmail::class, [
                'thread_id' => $thread->id,
                'from_id' => $to?->id,
                'to_id' => $from?->id,
                'body' => 'Принято, посмотрю и вернусь с ответом.',
                'has_seen' => true,
                'created_at' => $createdAt->copy()->addHours(2),
            ]);
        }
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @param  Collection<string, User>  $users
     */
    private function seedNotes($posts, $users): void
    {
        $author = $users->get('raziel@example.com');

        foreach ($posts->take(2) as $post) {
            $this->make(Note::class, [
                'post_id' => $post->id,
                'user_id' => $author?->id,
                'version' => 1,
                'is_active' => true,
                'type' => Note::TYPE_RECTANGLE,
                'geometry' => ['x' => 0.12, 'y' => 0.18, 'w' => 0.24, 'h' => 0.16],
                'body' => 'Демо-заметка: деталь композиции.',
            ]);
        }
    }

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedTagRelations($users): void
    {
        $raziel = $users->get('raziel@example.com');
        $catherine = $users->get('catherine@example.com');
        $vorador = $users->get('vorador@example.com');

        $tag = fn (string $name): Tag => $this->firstOrMake(Tag::class, ['name' => $name], [
            'slug' => Str::slug($name, '_'),
            'category' => Tag::CATEGORY_GENERAL,
        ]);

        $general = $tag('1girl');
        $solo = $tag('solo');
        $scenery = $tag('scenery');
        $outdoors = $tag('outdoors');
        $guro = $tag('guro');

        $this->firstOrMake(TagAlias::class, ['name' => '1girls'], [
            'alias_id' => $general->id,
            'is_pending' => false,
            'creator_id' => $raziel?->id,
            'reason' => 'Множественное число не используется.',
        ]);

        $this->firstOrMake(TagAlias::class, ['name' => 'landscape'], [
            'alias_id' => $scenery->id,
            'is_pending' => true,
            'creator_id' => $catherine?->id,
            'reason' => 'Синоним scenery.',
        ]);

        $this->firstOrMake(TagImplication::class, [
            'predicate_id' => $general->id,
            'consequent_id' => $solo->id,
        ], [
            'is_pending' => false,
            'creator_id' => $raziel?->id,
            'reason' => 'Почти всегда solo.',
        ]);

        $this->firstOrMake(TagImplication::class, [
            'predicate_id' => $scenery->id,
            'consequent_id' => $outdoors->id,
        ], [
            'is_pending' => true,
            'creator_id' => $catherine?->id,
            'reason' => 'Пейзаж обычно на улице.',
        ]);

        // Подписка хранит поисковый запрос, а не id тега (см. модель TagSubscription).
        $this->firstOrMake(TagSubscription::class, [
            'user_id' => $catherine?->id,
            'tag_query' => 'scenery',
        ], [
            'name' => 'Пейзажи',
            'is_visible_on_profile' => true,
        ]);

        // Чёрный список — нативный text[] тегов у пользователя (UserBlacklistedTag).
        $this->firstOrMake(UserBlacklistedTag::class, [
            'user_id' => $vorador?->id,
        ], [
            'tags' => ['guro'],
        ]);
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function refreshCounters($posts): void
    {
        foreach ($posts as $post) {
            $post->forceFill([
                'score' => (int) PostVote::query()->where('post_id', $post->id)->sum('score'),
                'favorites_count' => Favorite::query()->where('post_id', $post->id)->count(),
            ])->save();
        }
    }

    /**
     * Видео-пост: реальная фикстура E2E копируется в `originals`, кадр-превью
     * и WebM-сэмпл генерируются штатным `ffmpeg` (как в очереди обработки).
     */
    private function createVideoPost(?User $author): ?Post
    {
        $fixture = base_path('tests/e2e/fixtures/clip.mp4');

        if ($author === null || ! is_file($fixture)) {
            return null;
        }

        $md5 = md5('demo-video-'.$author->handle);
        $moment = Carbon::now()->subDays(4);
        $tags = ['vorador', 'video', 'mecha'];

        /** @var Post $post */
        $post = $this->make(Post::class, [
            'user_id' => $author->id,
            'source' => self::SOURCE_HOST.'video/1',
            'md5' => $md5,
            'file_ext' => 'webm',
            'file_size' => (int) filesize($fixture),
            'width' => 1280,
            'height' => 720,
            'rating' => Post::RATING_SAFE,
            'status' => Post::STATUS_ACTIVE,
            'visibility' => Post::VISIBILITY_PUBLIC,
            'parent_id' => null,
            'has_children' => false,
            'score' => 0,
            'favorites_count' => 0,
            'is_warehoused' => false,
            'tags_array' => $tags,
            'tags_string' => implode(' ', $tags),
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);

        $disk = Storage::disk((string) config('media.disk', 'media'));
        $original = sprintf('originals/%s/%s/%s.webm', $moment->format('Y'), $moment->format('m'), $md5);
        $preview = "previews/{$md5}/{$md5}-preview.jpg";
        $sample = "samples/{$md5}/{$md5}-sample.webm";

        foreach ([$original, $preview, $sample] as $path) {
            @mkdir(dirname($disk->path($path)), 0755, true);
        }

        $ffmpeg = (string) config('laravel-ffmpeg.ffmpeg.binaries', '/usr/bin/ffmpeg');
        $absoluteOriginal = $disk->path($original);

        // Оригинал — WebM: раздача `/media/*` проверена для этого типа (mp4-поток
        // в текущем стенде зависал; демо не должно зависеть от этого дефекта).
        $this->runProcess([
            $ffmpeg, '-y', '-i', $fixture, '-an', '-c:v', 'libvpx-vp9', '-crf', '42', '-b:v', '0',
            $absoluteOriginal,
        ]);
        $this->runProcess([
            $ffmpeg, '-y', '-ss', '0.5', '-i', $absoluteOriginal, '-vframes', '1',
            '-vf', 'scale=1280:-2', $disk->path($preview),
        ]);
        $this->runProcess([
            $ffmpeg, '-y', '-i', $absoluteOriginal, '-an', '-vf', 'scale=-2:480',
            '-c:v', 'libvpx-vp9', '-crf', '42', '-b:v', '0', $disk->path($sample),
        ]);

        $post->forceFill([
            'file_ext' => 'webm',
            'file_size' => is_file($absoluteOriginal) ? (int) filesize($absoluteOriginal) : 0,
        ])->save();

        $files = [
            [PostFile::TYPE_ORIGINAL, $original, 1280, 720],
            [PostFile::TYPE_PREVIEW, $preview, 1280, 720],
            [PostFile::TYPE_SAMPLE, $sample, 480, 270],
        ];

        foreach ($files as [$type, $path, $width, $height]) {
            $absolute = $disk->path($path);

            if (! is_file($absolute)) {
                continue;
            }

            $this->make(PostFile::class, [
                'post_id' => $post->id,
                'type' => $type,
                'disk' => 'media',
                'path' => $path,
                'width' => $width,
                'height' => $height,
                'size' => (int) (filesize($absolute) ?: 0),
                'crc32' => (int) sprintf('%u', crc32($path)),
                'metadata' => null,
                'created_at' => $moment,
            ]);
        }

        return $post;
    }

    /**
     * @param  list<string>  $command
     */
    private function runProcess(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(180);
        $process->run();
    }

    /**
     * Аватары героев: 256×256 PNG с инициалом на цветном фоне.
     *
     * @param  Collection<string, User>  $users
     */
    private function seedAvatars($users): void
    {
        $disk = Storage::disk((string) config('media.disk', 'media'));

        foreach ($users as $user) {
            $profile = UserProfile::query()->firstOrCreate(['user_id' => $user->id]);

            if ($profile->avatar_path !== null) {
                continue;
            }

            $size = 256;
            $seed = crc32($user->handle);
            $image = imagecreatetruecolor($size, $size);
            $background = $this->allocateColor(
                $image,
                30 + $seed % 120,
                40 + intdiv($seed, 8) % 120,
                60 + intdiv($seed, 64) % 120,
            );
            imagefilledrectangle($image, 0, 0, $size, $size, $background);

            $white = $this->allocateColor($image, 250, 250, 250);
            $initial = mb_strtoupper(mb_substr((string) $user->name, 0, 1));
            imagestring($image, 5, 120, 118, $initial, $white);

            $path = "avatars/{$user->id}.png";
            $absolute = $disk->path($path);
            @mkdir(dirname($absolute), 0755, true);
            imagepng($image, $absolute);
            imagedestroy($image);

            $profile->forceFill(['avatar_path' => $path])->save();
        }
    }

    /**
     * Жалобы на посты (одна в очереди, одна разобранная) и спам-комментарий.
     *
     * @param  Collection<int, Post>  $posts
     * @param  Collection<string, User>  $users
     */
    private function seedFlagsAndModeration($posts, $users): void
    {
        if (DB::table('flagged_post_details')->count() === 0 && $posts->isNotEmpty()) {
            $reporter = $users->get('kain@example.com');
            $moderator = $users->get('raziel@example.com');

            $pending = $posts->get(2) ?? $posts->first();
            $resolved = $posts->get(3) ?? $posts->last();

            DB::table('flagged_post_details')->insert([
                [
                    'post_id' => $pending->id,
                    'user_id' => $reporter?->id,
                    'reason' => 'Демо-жалоба: подозрение на дубликат.',
                    'is_resolved' => false,
                    'resolved_by' => null,
                    'resolved_at' => null,
                    'created_at' => Carbon::now()->subDays(2),
                ],
                [
                    'post_id' => $resolved->id,
                    'user_id' => $reporter?->id,
                    'reason' => 'Демо-жалоба: неверный рейтинг.',
                    'is_resolved' => true,
                    'resolved_by' => $moderator?->id,
                    'resolved_at' => Carbon::now()->subDay(),
                    'created_at' => Carbon::now()->subDays(3),
                ],
            ]);
        }

        if (Comment::query()->where('is_spam', true)->count() === 0) {
            Comment::query()->first()?->forceFill(['is_spam' => true])->save();
        }
    }

    /**
     * Админ-раздел: бан и IP-бан, действие модерации, задачи очереди,
     * события аналитики, репутация и IP-логи.
     *
     * @param  Collection<string, User>  $users
     */
    private function seedAdminExtras($users): void
    {
        /** @var User $troll */
        $troll = $this->firstOrMake(User::class, ['email' => 'troll@example.com'], [
            'name' => 'Troll',
            'handle' => 'troll',
            'password' => Hash::make('password'),
            'email_verified_at' => Carbon::now(),
        ]);
        $troll->syncRoles(['user']);

        $admin = $users->get('raziel@example.com');
        $regular = $users->get('catherine@example.com');

        if (DB::table('bans')->count() === 0) {
            DB::table('bans')->insert([
                'user_id' => $troll->id,
                'reason' => 'Демо-бан: спам в комментариях.',
                'expires_at' => null,
                'banned_by' => $admin?->id,
                'created_at' => Carbon::now()->subDays(2),
            ]);
        }

        if (DB::table('ip_bans')->count() === 0) {
            DB::table('ip_bans')->insert([
                'ip_addr' => '203.0.113.66',
                'reason' => 'Демо IP-бан: накрутка голосов.',
                'expires_at' => null,
                'banned_by' => $admin?->id,
                'created_at' => Carbon::now()->subDay(),
            ]);
        }

        if (DB::table('moderation_actions')->count() === 0) {
            DB::table('moderation_actions')->insert([
                'actor_id' => $admin?->id,
                'action' => 'ban_user',
                'subject_type' => 'user',
                'subject_id' => $troll->id,
                'reason' => 'Спам в комментариях',
                'metadata' => json_encode(['demo' => true, 'days' => 7], JSON_THROW_ON_ERROR),
                'created_at' => Carbon::now()->subDays(2),
            ]);
        }

        if (DB::table('job_tasks')->count() === 0) {
            $jobs = [
                ['type' => 'image', 'status' => 'completed', 'progress' => 100, 'error_message' => null],
                ['type' => 'video', 'status' => 'failed', 'progress' => 40, 'error_message' => 'ffmpeg: демо-ошибка обработки'],
                ['type' => 'image', 'status' => 'running', 'progress' => 60, 'error_message' => null],
            ];

            foreach ($jobs as $index => $job) {
                DB::table('job_tasks')->insert([
                    'ulid' => (string) Str::ulid(),
                    'user_id' => $regular?->id,
                    'type' => $job['type'],
                    'status' => $job['status'],
                    'progress' => $job['progress'],
                    'data' => json_encode(['demo' => true], JSON_THROW_ON_ERROR),
                    'error_message' => $job['error_message'],
                    'created_at' => Carbon::now()->subHours(6 - $index),
                    'updated_at' => Carbon::now()->subHours(5 - $index),
                ]);
            }
        }

        if (DB::table('analytics_events')->count() === 0) {
            // Типы событий — как у слушателей (AggregateDailyAnalyticsJob считает по ним).
            $types = ['posts.viewed', 'searches.count', 'users.registered', 'comments.posted', 'posts.uploaded'];

            for ($i = 0; $i < 48; $i++) {
                DB::table('analytics_events')->insert([
                    'event_type' => $types[$i % count($types)],
                    'user_id' => $users->values()[$i % $users->count()]->id,
                    'session_hash' => hash('sha256', 'demo-session-'.$i),
                    'subject_type' => 'post',
                    'subject_id' => 1 + ($i % 24),
                    'properties' => json_encode(['demo' => true, 'index' => $i], JSON_THROW_ON_ERROR),
                    'ip_hash' => hash('sha256', 'demo-ip-'.$i),
                    'created_at' => Carbon::now()->subDays($i % 14)->subMinutes($i * 7),
                ]);
            }

            // Пересобираем дневные агрегаты за две недели (джоб идемпотентен).
            for ($day = 0; $day < 14; $day++) {
                (new AggregateDailyAnalyticsJob(Carbon::now()->subDays($day)->toDateString()))->handle();
            }
        }

        if (DB::table('user_records')->count() === 0) {
            DB::table('user_records')->insert([
                ['user_id' => $regular?->id, 'reported_by' => $admin?->id, 'is_positive' => true, 'body' => 'Помогает с тегами и находит источники.', 'created_at' => Carbon::now()->subDays(9)],
                ['user_id' => $troll->id, 'reported_by' => $admin?->id, 'is_positive' => false, 'body' => 'Спам в комментариях.', 'created_at' => Carbon::now()->subDays(2)],
            ]);
        }

        if (DB::table('ip_logs')->count() === 0) {
            for ($i = 0; $i < 5; $i++) {
                DB::table('ip_logs')->insert([
                    'user_id' => $users->values()[$i % $users->count()]->id,
                    'ip_addr' => '127.0.0.1',
                    'created_at' => Carbon::now()->subHours($i + 1),
                ]);
            }
        }
    }
}
