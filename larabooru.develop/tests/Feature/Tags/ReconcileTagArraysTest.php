<?php

use App\Models\Post;
use App\Models\Tag;
use App\Support\Tags\PostTagArrays;
use Illuminate\Support\Facades\Artisan;

/**
 * B3 ревью 2026-12-12: команда сверки `tags_array` ↔ `post_tag` — dry-run
 * находит расхождения и отдаёт код 1, `--fix` чинит, повторный прогон чист,
 * задача запланирована.
 */
function reconcileTag(string $name): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => str_replace('_', '-', $name),
        'category' => Tag::CATEGORY_GENERAL,
    ]);
}

/**
 * Пост с реальной связью тега и испорченной денормализацией.
 */
function driftedPost(string $name = 'reconcile_tag'): Post
{
    $tag = reconcileTag($name);
    $post = Post::factory()->create();
    $post->tags()->attach($tag->id);
    PostTagArrays::sync($post);

    $post->forceFill([
        'tags_array' => [$name, 'stale_tag'],
        'tags_string' => $name.' stale_tag',
    ])->saveQuietly();

    return $post->refresh();
}

test('dry run reports drift and exits with failure', function () {
    $post = driftedPost();

    $this->artisan('tags:reconcile-arrays')->assertExitCode(1);

    // Без `--fix` данные не тронуты.
    expect($post->refresh()->tags_array)->toBe(['reconcile_tag', 'stale_tag']);
});

test('fix repairs drift and a second run is clean', function () {
    $post = driftedPost();

    $this->artisan('tags:reconcile-arrays --fix')->assertExitCode(0);

    expect($post->refresh()->tags_array)->toBe(['reconcile_tag'])
        ->and($post->tags_string)->toBe('reconcile_tag');

    $this->artisan('tags:reconcile-arrays')->assertExitCode(0);
});

test('untagged posts are not reported as drift', function () {
    Post::factory()->create(['tags_array' => [], 'tags_string' => '']);

    $this->artisan('tags:reconcile-arrays')->assertExitCode(0);
});

test('limit stops after the requested number of mismatches', function () {
    $one = driftedPost('limit_one');
    $two = driftedPost('limit_two');

    $this->artisan('tags:reconcile-arrays --fix --limit=1')->assertExitCode(0);

    $stillDrifted = collect([$one, $two])
        ->filter(fn (Post $post): bool => str_contains((string) $post->refresh()->tags_string, 'stale_tag'));

    expect($stillDrifted)->toHaveCount(1);

    // Второй прогон без лимита дочищает оставшееся.
    $this->artisan('tags:reconcile-arrays --fix')->assertExitCode(0);

    expect(collect([$one, $two])
        ->filter(fn (Post $post): bool => str_contains((string) $post->refresh()->tags_string, 'stale_tag')))
        ->toHaveCount(0);
});

test('the reconcile command is scheduled', function () {
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('tags:reconcile-arrays');
});
