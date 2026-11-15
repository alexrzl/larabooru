<?php

use App\Events\PostTagsUpdated;
use App\Jobs\RecomputeRelatedTagsJob;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Repositories\PostRepository;
use App\Repositories\TagRepository;
use App\Repositories\UserRepository;
use App\Services\Tags\RelatedTagsService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ФАЗА 4.2 + 4.4 — кэш связанных тегов и кэширующие репозитории
 * (TZ_DEVELOPER.md 4.2, 4.4, docs/dev-phase-04.md).
 */
function tagWith(string $name): Tag
{
    return Tag::query()->firstOrCreate(['name' => $name], ['slug' => Str::slug($name)]);
}

/**
 * Пост с тегами: pivot + `tags_array` (как это делает UpdatePostTagsAction).
 *
 * @param  list<string>  $tags
 */
function postWithTagNames(array $tags, array $attributes = []): Post
{
    $post = Post::factory()->create($attributes);

    $ids = array_map(fn (string $name): int => tagWith($name)->id, $tags);
    $post->tags()->attach($ids);
    $post->update(['tags_array' => $tags, 'tags_string' => implode(' ', $tags)]);

    return $post->refresh();
}

test('related tags compute returns co-occurring tags ordered by shared count', function () {
    postWithTagNames(['1girl', 'cat_ears', 'blue_eyes']);
    postWithTagNames(['1girl', 'cat_ears']);
    postWithTagNames(['1girl', 'solo']);

    $related = app(RelatedTagsService::class)->compute(tagWith('1girl'));

    expect(array_column($related, 'name'))->toBe(['cat_ears', 'blue_eyes', 'solo'])
        ->and($related[0]['count'])->toBe(2)
        ->and($related[1]['count'])->toBe(1);
});

test('related tags are cached in the tag row and reused until refreshed', function () {
    postWithTagNames(['1girl', 'cat_ears']);

    $service = app(RelatedTagsService::class);
    $tag = tagWith('1girl');

    $first = $service->related($tag);
    expect(array_column($first, 'name'))->toBe(['cat_ears'])
        ->and($tag->refresh()->cached_related_expires_at)->not->toBeNull()
        ->and($service->isFresh($tag))->toBeTrue();

    // Меняем данные в обход событий моделей: свежий кэш отдаёт прежнее значение…
    DB::table('post_tag')->where('tag_id', $tag->id)->delete();
    expect(array_column($service->related($tag), 'name'))->toBe(['cat_ears']);

    // …а принудительный пересчёт видит реальное состояние.
    expect($service->related($tag, forceRefresh: true))->toBe([]);
});

test('expired related tags cache is recomputed on read', function () {
    postWithTagNames(['1girl', 'cat_ears']);

    $tag = tagWith('1girl');
    DB::table('tags')->where('id', $tag->id)->update([
        'cached_related' => json_encode([['id' => 999, 'name' => 'stale', 'category' => 'general', 'count' => 1]]),
        'cached_related_expires_at' => now()->subHour(),
    ]);
    Cache::forget(app(RelatedTagsService::class)->cacheKey((int) $tag->id));

    $related = app(RelatedTagsService::class)->related($tag->refresh());

    expect(array_column($related, 'name'))->toBe(['cat_ears']);
});

test('post tags updated event invalidates cache and dispatches recompute job', function () {
    postWithTagNames(['1girl', 'cat_ears']);

    $service = app(RelatedTagsService::class);
    $tag = tagWith('1girl');
    $service->related($tag);
    expect($tag->refresh()->cached_related)->not->toBeNull();

    Bus::fake([RecomputeRelatedTagsJob::class]);

    PostTagsUpdated::dispatch(
        Post::query()->firstOrFail(),
        ['1girl', 'blue_eyes'],
        ['1girl', 'cat_ears'],
    );

    expect($tag->refresh()->cached_related)->toBeNull()
        ->and($tag->cached_related_expires_at)->toBeNull();

    Bus::assertDispatched(RecomputeRelatedTagsJob::class);
});

test('changing post tags through the model invalidates the related cache', function () {
    $post = postWithTagNames(['1girl', 'cat_ears']);

    $tag = tagWith('1girl');
    app(RelatedTagsService::class)->related($tag);
    expect($tag->refresh()->cached_related)->not->toBeNull();

    Bus::fake([RecomputeRelatedTagsJob::class]);

    $post->update(['tags_array' => ['1girl', 'solo'], 'tags_string' => '1girl solo']);

    expect($tag->refresh()->cached_related)->toBeNull();
    Bus::assertDispatched(RecomputeRelatedTagsJob::class);
});

test('recompute related tags job refreshes tags of a post', function () {
    $post = postWithTagNames(['1girl', 'cat_ears', 'blue_eyes']);

    $service = app(RelatedTagsService::class);
    $oneGirl = tagWith('1girl');
    $service->invalidate($oneGirl);

    $tagIds = Tag::query()->whereIn('name', ['1girl', 'cat_ears'])->pluck('id')->all();

    (new RecomputeRelatedTagsJob($tagIds))->handle($service);

    expect(array_column($service->related($oneGirl->refresh()), 'name'))->toContain('cat_ears')
        ->and($post->tags_array)->toHaveCount(3);
});

test('post repository caches the model and invalidates it', function () {
    $post = Post::factory()->create(['source' => 'https://first.test/a']);
    $repository = app(PostRepository::class);

    expect($repository->findCached($post->id)?->source)->toBe('https://first.test/a')
        ->and(Cache::has($repository->cacheKey($post->id)))->toBeTrue();

    // Значение берётся из кэша, даже если в БД уже другое.
    DB::table('posts')->where('id', $post->id)->update(['source' => 'https://second.test/b']);
    expect($repository->findCached($post->id)?->source)->toBe('https://first.test/a');

    $repository->invalidateCache($post->id);
    expect(Cache::has($repository->cacheKey($post->id)))->toBeFalse()
        ->and($repository->findCached($post->id)?->source)->toBe('https://second.test/b');
});

test('post repository caches counters with a short ttl', function () {
    $post = Post::factory()->create(['score' => 7, 'favorites_count' => 2]);
    $repository = app(PostRepository::class);

    $counters = $repository->countersCached($post->id);

    expect($counters)->not->toBeNull()
        ->and($counters['score'])->toBe(7)
        ->and($counters['favorites_count'])->toBe(2)
        ->and(PostRepository::TTL_COUNTERS)->toBe(300)
        ->and(PostRepository::TTL_POST)->toBe(3600);

    $repository->invalidateCounters($post->id);
    expect(Cache::has($repository->countersKey($post->id)))->toBeFalse();
});

test('tag and user repositories cache models with the documented keys', function () {
    $tag = tagWith('cat_ears');
    $user = User::factory()->create();

    $tagRepository = app(TagRepository::class);
    $userRepository = app(UserRepository::class);

    expect($tagRepository->findCached($tag->id)?->name)->toBe('cat_ears')
        ->and(Cache::has('tag:'.$tag->id))->toBeTrue()
        ->and(TagRepository::TTL_TAG)->toBe(3600)
        ->and($userRepository->findCached($user->id)?->id)->toBe($user->id)
        ->and(Cache::has('user:'.$user->id))->toBeTrue();

    $tagRepository->invalidateCache($tag->id);
    $userRepository->invalidateCache($user->id);

    expect(Cache::has('tag:'.$tag->id))->toBeFalse()
        ->and(Cache::has('user:'.$user->id))->toBeFalse();
});
