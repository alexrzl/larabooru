<?php

use App\Models\Comment;
use App\Models\Favorite;
use App\Models\Pool;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TagCategorySeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * AI-Фаза 4.2 — сидеры (docs/ai-phase-04.md).
 */
test('tag category seeder creates tags of all five categories and is idempotent', function () {
    $this->seed(TagCategorySeeder::class);
    $first = Tag::query()->count();

    $this->seed(TagCategorySeeder::class);

    expect($first)->toBeGreaterThan(0)
        ->and(Tag::query()->count())->toBe($first)
        ->and(Tag::query()->distinct()->pluck('category')->sort()->values()->all())->toBe([
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_META,
        ]);
});

test('test data seeder fills the database with users, posts, tags and pools', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $seeder = new TestDataSeeder;
    $seeder->users = 4;
    $seeder->posts = 6;
    $seeder->tags = 15;
    $seeder->pools = 2;
    $seeder->run();

    expect(User::query()->count())->toBe(4)
        ->and(Tag::query()->count())->toBe(15)
        ->and(Post::query()->count())->toBe(6)
        ->and(Pool::query()->count())->toBe(2)
        ->and(Post::query()->whereNotNull('tags_string')->count())->toBe(6)
        ->and(Post::query()->has('files')->count())->toBe(6)
        ->and(Comment::query()->count())->toBeGreaterThan(0)
        ->and(Favorite::query()->count())->toBeGreaterThan(0);

    // Роли раздаются: 1 админ, 2 модератора, остальные — user.
    expect(User::query()->role('admin')->count())->toBe(1)
        ->and(User::query()->role('moderator')->count())->toBe(2);

    // Пулы связаны с постами и post_count пересчитан.
    Pool::query()->each(function (Pool $pool): void {
        expect($pool->posts()->count())->toBeGreaterThan(0)
            ->and($pool->post_count)->toBe($pool->posts()->count());
    });

    // Теги отсортированы по категориям (ADR-0010): general идёт раньше meta.
    $post = Post::query()->whereNotNull('tags_string')->firstOrFail();
    $names = explode(' ', (string) $post->tags_string);
    $categories = Tag::query()->whereIn('name', $names)->pluck('category', 'name');

    $positions = collect($names)
        ->map(fn (string $name): int => (int) array_search($categories[$name] ?? Tag::CATEGORY_META, [
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_META,
        ], true))
        ->values()
        ->all();

    expect($positions)->toBe(collect($positions)->sort()->values()->all());
});

test('posts get a ulid even when model events are disabled', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    // `DatabaseSeeder` использует `WithoutModelEvents` → событие `creating` не
    // срабатывает, поэтому ULID обязан выставляться в `initializeHasPublicUlid`.
    // До фикса сидинг полного стенда падал: `null value in column "ulid"`.
    Model::withoutEvents(function (): void {
        $seeder = new TestDataSeeder;
        $seeder->users = 2;
        $seeder->posts = 3;
        $seeder->tags = 5;
        $seeder->pools = 1;
        $seeder->run();
    });

    expect(Post::query()->count())->toBe(3)
        ->and(Post::query()->whereNull('ulid')->count())->toBe(0)
        ->and(Pool::query()->whereNull('ulid')->count())->toBe(0)
        ->and(Comment::query()->whereNull('ulid')->count())->toBe(0);
});

test('test data seeder with media runs the upload pipeline', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $seeder = new TestDataSeeder;
    $seeder->users = 2;
    $seeder->posts = 2;
    $seeder->tags = 5;
    $seeder->pools = 1;
    $seeder->withMedia = true;
    $seeder->run();

    $posts = Post::query()->with('files')->get();

    expect($posts)->toHaveCount(2);

    foreach ($posts as $post) {
        expect($post->status)->toBe(Post::STATUS_ACTIVE)
            ->and($post->width)->toBeGreaterThan(0)
            ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
            ->and($post->files()->where('type', PostFile::TYPE_PREVIEW)->exists())->toBeTrue()
            ->and($post->files()->where('type', PostFile::TYPE_SAMPLE)->exists())->toBeTrue();
    }

    // Чистим только созданные сидером файлы: `deleteDirectory` снёс бы
    // .gitignore-заглушки каталогов медиа.
    $disk = Storage::disk((string) config('media.disk', 'media'));

    PostFile::query()->pluck('path')->each(function (string $path) use ($disk): void {
        $disk->delete($path);
    });
});
