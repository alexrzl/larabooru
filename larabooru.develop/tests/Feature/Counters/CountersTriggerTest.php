<?php

use App\Actions\Posts\UpdatePostTagsAction;
use App\Actions\Tags\MassEditTagsAction;
use App\Events\PostTagsUpdated;
use App\Jobs\ApplyTagAliasJob;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\RewriteTagArraysJob;
use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\User;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Шаг 2 ревью 2026-12-12 (A3+B1): пересчёт счётчиков только при значимых
 * изменениях и ровно один раз на массовую операцию; единая точка события
 * `PostTagsUpdated` — `UpdatePostTagsAction`.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function triggerUser(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

/**
 * Пост с одним тегом, поставленным прод-путём (Action), и самим тегом.
 *
 * @return array{0: Post, 1: Tag}
 */
function taggedPost(string $name = 'trigger_tag', string $rating = Post::RATING_SAFE): array
{
    $user = triggerUser();
    $post = Post::factory()->create(['user_id' => $user->id, 'rating' => $rating]);

    app(UpdatePostTagsAction::class)->execute($user, $post, [$name]);

    return [$post->refresh(), Tag::query()->where('name', $name)->firstOrFail()];
}

/**
 * Счётчик SQL-запросов, которые реально пересчитывают `tags.post_count`.
 */
final class CounterWatch
{
    public int $count = 0;
}

function watchCounterUpdates(): CounterWatch
{
    $watch = new CounterWatch;

    DB::listen(function ($query) use ($watch): void {
        if (str_contains($query->sql, 'set "post_count"')) {
            $watch->count++;
        }
    });

    return $watch;
}

test('unrelated post saves do not recompute tag counters', function () {
    [$post, $tag] = taggedPost();

    DB::table('tags')->where('id', $tag->id)->update(['post_count' => 999, 'safe_post_count' => 999]);

    // Ширина/размер/кадры/скачивания не влияют на счётчики — пересчёта нет.
    $post->update(['width' => 111, 'file_size' => 222, 'downloads_count' => 7, 'frames_count' => 3]);

    $tag->refresh();
    expect($tag->post_count)->toBe(999)
        ->and($tag->safe_post_count)->toBe(999);

    // А значимое изменение (rating) — пересчитывает.
    $post->update(['rating' => Post::RATING_QUESTIONABLE]);

    $tag->refresh();
    expect($tag->post_count)->toBe(1)
        ->and($tag->safe_post_count)->toBe(0);
});

test('tag update dispatches PostTagsUpdated exactly once', function () {
    Event::fake([PostTagsUpdated::class]);

    $user = triggerUser();
    $post = Post::factory()->create(['user_id' => $user->id]);
    $action = app(UpdatePostTagsAction::class);

    $action->execute($user, $post, ['once_tag']);
    Event::assertDispatchedTimes(PostTagsUpdated::class, 1);

    // Смена рейтинга не меняет состав тегов — события нет.
    $post->update(['rating' => Post::RATING_QUESTIONABLE]);
    Event::assertDispatchedTimes(PostTagsUpdated::class, 1);

    // Повторная правка тем же набором — события тоже нет.
    $action->execute($user, $post, ['once_tag']);
    Event::assertDispatchedTimes(PostTagsUpdated::class, 1);
});

test('recomputeTags with an empty list does nothing', function () {
    $watch = watchCounterUpdates();

    expect(app(CountersService::class)->recomputeTags([]))->toBe(0)
        ->and($watch->count)->toBe(0);
});

test('applying an alias recomputes counters once for the whole batch', function () {
    $user = triggerUser();

    $target = Tag::query()->create(['name' => 'cat_ears', 'slug' => 'cat-ears', 'category' => Tag::CATEGORY_GENERAL]);
    $source = Tag::query()->create(['name' => 'nekomimi', 'slug' => 'nekomimi', 'category' => Tag::CATEGORY_GENERAL]);

    for ($i = 0; $i < 3; $i++) {
        $post = Post::factory()->create(['user_id' => $user->id, 'rating' => Post::RATING_SAFE]);
        $post->tags()->attach($source->id);
        $post->forceFill(['tags_array' => ['nekomimi'], 'tags_string' => 'nekomimi'])->saveQuietly();
    }

    $alias = TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => false]);
    $watch = watchCounterUpdates();

    app()->call([new ApplyTagAliasJob($alias->id), 'handle']);

    expect($watch->count)->toBe(1)
        ->and((int) Tag::query()->withTrashed()->findOrFail($source->id)->post_count)->toBe(0)
        ->and((int) $target->refresh()->post_count)->toBe(3);
});

test('rewriting tag arrays does not touch counters', function () {
    [$post, $tag] = taggedPost('rewrite_tag');

    DB::table('tags')->where('id', $tag->id)->update(['post_count' => 999, 'safe_post_count' => 999]);

    (new RewriteTagArraysJob($tag->id))->handle();

    $tag->refresh();
    expect($tag->post_count)->toBe(999)
        ->and($tag->safe_post_count)->toBe(999)
        ->and($post->refresh()->tags_array)->toBe(['rewrite_tag']);
});

test('mass edit recomputes counters once per batch', function () {
    $user = triggerUser();
    $posts = Post::factory()->count(3)->create(['user_id' => $user->id, 'rating' => Post::RATING_SAFE]);

    $watch = watchCounterUpdates();

    app(MassEditTagsAction::class)->execute($user, $posts->pluck('id')->all(), ['bulk_tag'], []);

    expect($watch->count)->toBe(1)
        ->and((int) Tag::query()->where('name', 'bulk_tag')->value('post_count'))->toBe(3)
        ->and((int) Tag::query()->where('name', 'bulk_tag')->value('safe_post_count'))->toBe(3);
});

test('soft delete and restore recompute counters exactly once each', function () {
    [$post, $tag] = taggedPost('delete_restore_tag');

    $watch = watchCounterUpdates();

    $post->delete();

    expect($watch->count)->toBe(1)
        ->and((int) $tag->refresh()->post_count)->toBe(0);

    // `restore()` вызывает и `updated`, и `restored`: гейт без `deleted_at`
    // даёт ровно один пересчёт, а не два.
    $post->restore();

    expect($watch->count)->toBe(2)
        ->and((int) $tag->refresh()->post_count)->toBe(1);
});

test('applying an alias invalidates cached posts of the batch', function () {
    $user = triggerUser();

    $target = Tag::query()->create(['name' => 'alias_target', 'slug' => 'alias-target', 'category' => Tag::CATEGORY_GENERAL]);
    $source = Tag::query()->create(['name' => 'alias_source', 'slug' => 'alias-source', 'category' => Tag::CATEGORY_GENERAL]);

    $post = Post::factory()->create(['user_id' => $user->id, 'rating' => Post::RATING_SAFE]);
    $post->tags()->attach($source->id);
    $post->forceFill(['tags_array' => ['alias_source'], 'tags_string' => 'alias_source'])->saveQuietly();

    $repository = app(PostRepository::class);
    $repository->findCached($post->id);
    expect(Cache::has($repository->cacheKey($post->id)))->toBeTrue();

    $alias = TagAlias::query()->create(['name' => 'alias_source', 'alias_id' => $target->id, 'is_pending' => false]);
    app()->call([new ApplyTagAliasJob($alias->id), 'handle']);

    // `saveQuietly` не дергает observer — кэш сбрасываем явно пачкой.
    expect(Cache::has($repository->cacheKey($post->id)))->toBeFalse()
        ->and(Cache::has($repository->countersKey($post->id)))->toBeFalse();
});

test('uploading a tagged post ends with correct tag counters', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $source = sys_get_temp_dir().'/larabooru-counters-'.uniqid().'.png';
    app(ImageManager::class)->createImage(64, 48)->fill('#22aa66')->encodeUsingFormat(Format::PNG)->save($source);

    $post = Post::factory()->pending()->create(['rating' => Post::RATING_SAFE]);
    $tempPath = 'tmp/counters-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, ['upload_tag']);

    $tag = Tag::query()->where('name', 'upload_tag')->firstOrFail();

    expect((int) $tag->post_count)->toBe(1)
        ->and((int) $tag->safe_post_count)->toBe(1);

    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});
