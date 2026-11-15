<?php

use App\Jobs\RecomputeAllCountersJob;
use App\Models\Favorite;
use App\Models\Pool;
use App\Models\Post;
use App\Models\PostVote;
use App\Models\Tag;
use App\Services\Counters\CountersService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ФАЗА 4.3 — счётчики через наблюдателей и ночной пересчёт
 * (TZ_DEVELOPER.md 4.3, docs/dev-phase-04.md).
 */
function postWithTags(array $tags, array $attributes = []): Post
{
    $post = Post::factory()->create($attributes);

    $tagIds = [];

    foreach ($tags as $name) {
        $tagIds[] = Tag::query()->firstOrCreate(
            ['name' => $name],
            ['slug' => Str::slug($name)],
        )->id;
    }

    $post->tags()->attach($tagIds);
    $post->update(['tags_array' => $tags, 'tags_string' => implode(' ', $tags)]);

    return $post->refresh();
}

function tagCounters(string $name): array
{
    $tag = Tag::query()->where('name', $name)->firstOrFail();

    return [(int) $tag->post_count, (int) $tag->safe_post_count];
}

test('tag counters count only active posts and safe ones separately', function () {
    postWithTags(['1girl'], ['status' => Post::STATUS_ACTIVE, 'rating' => Post::RATING_SAFE]);
    postWithTags(['1girl'], ['status' => Post::STATUS_ACTIVE, 'rating' => Post::RATING_EXPLICIT]);
    postWithTags(['1girl'], ['status' => Post::STATUS_PENDING, 'rating' => Post::RATING_SAFE]);

    expect(tagCounters('1girl'))->toBe([2, 1]);
});

test('tag counters follow status, rating and soft delete', function () {
    $post = postWithTags(['cat_ears'], ['status' => Post::STATUS_ACTIVE, 'rating' => Post::RATING_SAFE]);

    expect(tagCounters('cat_ears'))->toBe([1, 1]);

    $post->update(['rating' => Post::RATING_QUESTIONABLE]);
    expect(tagCounters('cat_ears'))->toBe([1, 0]);

    $post->update(['status' => Post::STATUS_PENDING]);
    expect(tagCounters('cat_ears'))->toBe([0, 0]);

    $post->update(['status' => Post::STATUS_ACTIVE]);
    expect(tagCounters('cat_ears'))->toBe([1, 0]);

    $post->delete();
    expect(tagCounters('cat_ears'))->toBe([0, 0]);

    $post->restore();
    expect(tagCounters('cat_ears'))->toBe([1, 0]);
});

test('tag counters follow tags_array changes', function () {
    $post = postWithTags(['1girl', 'cat_ears']);

    expect(tagCounters('1girl'))->toBe([1, 1])
        ->and(tagCounters('cat_ears'))->toBe([1, 1]);

    $blueEyes = Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes']);
    $catEars = Tag::query()->where('name', 'cat_ears')->firstOrFail();

    $post->tags()->sync([$catEars->id, $blueEyes->id]);
    $post->update(['tags_array' => ['cat_ears', 'blue_eyes'], 'tags_string' => 'cat_ears blue_eyes']);

    expect(tagCounters('1girl'))->toBe([0, 0])
        ->and(tagCounters('cat_ears'))->toBe([1, 1])
        ->and(tagCounters('blue_eyes'))->toBe([1, 1]);
});

test('post score follows votes', function () {
    $post = Post::factory()->create();

    $up = PostVote::factory()->create(['post_id' => $post->id, 'score' => 1]);
    expect((int) $post->refresh()->score)->toBe(1);

    PostVote::factory()->create(['post_id' => $post->id, 'score' => -1]);
    expect((int) $post->refresh()->score)->toBe(0);

    // Массовые операции (query builder) не вызывают события моделей — счётчики
    // выравнивает ночной RecomputeAllCountersJob.
    $up->delete();
    expect((int) $post->refresh()->score)->toBe(-1);
});

test('post favorites counter follows favorites', function () {
    $post = Post::factory()->create();

    $favorite = Favorite::factory()->create(['post_id' => $post->id]);
    expect((int) $post->refresh()->favorites_count)->toBe(1);

    $favorite->delete();
    expect((int) $post->refresh()->favorites_count)->toBe(0);
});

test('pool counter is recomputed on save and after pivot changes', function () {
    $pool = Pool::factory()->create();
    $posts = Post::factory()->count(2)->create();

    $pool->posts()->attach($posts->pluck('id')->all());

    // Изменения состава пула не вызывают событий моделей — пересчитываем сервисом
    // (так это делают Actions Фазы 6) и ночным job.
    app(CountersService::class)->recomputePools([$pool->id]);
    expect((int) $pool->refresh()->post_count)->toBe(2);

    $pool->update(['name' => 'Обновлённое имя']);
    expect((int) $pool->refresh()->post_count)->toBe(2);

    $posts->first()->delete();
    (new RecomputeAllCountersJob)->handle(app(CountersService::class));
    expect((int) $pool->refresh()->post_count)->toBe(1);
});

test('nightly job restores tampered counters', function () {
    $post = postWithTags(['1girl'], ['rating' => Post::RATING_SAFE]);
    Favorite::factory()->create(['post_id' => $post->id]);
    PostVote::factory()->create(['post_id' => $post->id, 'score' => 5]);
    $pool = Pool::factory()->create();
    $pool->posts()->attach($post->id);

    DB::table('tags')->update(['post_count' => 0, 'safe_post_count' => 0]);
    DB::table('posts')->update(['score' => 0, 'favorites_count' => 0]);
    DB::table('pools')->update(['post_count' => 0]);

    (new RecomputeAllCountersJob)->handle(app(CountersService::class));

    expect(tagCounters('1girl'))->toBe([1, 1])
        ->and((int) $post->refresh()->score)->toBe(5)
        ->and((int) $post->refresh()->favorites_count)->toBe(1)
        ->and((int) $pool->refresh()->post_count)->toBe(1);
});

test('nightly job is scheduled', function () {
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('recompute-all-counters');
});
