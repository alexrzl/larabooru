<?php

use App\Actions\Artists\MergeArtistsAction;
use App\Actions\Posts\UpdatePostTagsAction;
use App\Actions\Tags\MassEditTagsAction;
use App\Jobs\MassEditTagsJob;
use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\JobTask;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use App\Services\Artists\UrlNormalizerService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Validation\ValidationException;

/**
 * AI-Фаза 6.4/6.2 — нормализация ссылок художника, слияние художников,
 * массовая правка тегов с прогрессом.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function staff(): User
{
    return tap(User::factory()->create())->assignRole('admin');
}

test('artist urls are normalized to a canonical form', function () {
    $service = app(UrlNormalizerService::class);

    expect($service->normalize('https://www.Pixiv.net/en/artworks/123/?utm_source=x#frag'))
        ->toBe('https://pixiv.net/en/artworks/123')
        ->and($service->normalize('https://twitter.com/user/'))
        ->toBe('https://twitter.com/user')
        ->and($service->normalize('https://example.com/page?b=2&a=1&fbclid=abc'))
        ->toBe('https://example.com/page?a=1&b=2')
        ->and($service->normalize('  '))
        ->toBe('');
});

test('the observer fills normalized_url on save', function () {
    $artist = Artist::factory()->create();

    $url = ArtistUrl::query()->create([
        'artist_id' => $artist->id,
        'url' => 'https://www.Example.com/Gallery/?utm_medium=mail',
    ]);

    expect($url->refresh()->normalized_url)->toBe('https://example.com/Gallery');
});

test('merging artists moves links, rebinds aliases and logs the action', function () {
    $admin = staff();
    $source = Artist::factory()->create(['name' => 'source_artist']);
    $target = Artist::factory()->create(['name' => 'target_artist']);
    $child = Artist::factory()->create(['name' => 'child_artist', 'alias_id' => $source->id]);

    $shared = 'https://pixiv.net/en/artworks/1';
    ArtistUrl::query()->create(['artist_id' => $target->id, 'url' => $shared, 'normalized_url' => $shared]);
    ArtistUrl::query()->create(['artist_id' => $source->id, 'url' => $shared.'/', 'normalized_url' => $shared]);
    ArtistUrl::query()->create(['artist_id' => $source->id, 'url' => 'https://twitter.com/source', 'normalized_url' => 'https://twitter.com/source']);

    $merged = app(MergeArtistsAction::class)->execute($admin, $source, $target);

    expect($merged->id)->toBe($target->id)
        ->and(Artist::query()->whereKey($source->id)->exists())->toBeFalse()
        ->and(Artist::query()->whereKey($child->id)->value('alias_id'))->toBe($target->id)
        ->and(ArtistUrl::query()->where('artist_id', $target->id)->count())->toBe(2)
        ->and(ModerationAction::query()->where('action', 'artist_merge')->count())->toBe(1);
});

test('merging an artist with itself is rejected', function () {
    $admin = staff();
    $artist = Artist::factory()->create();

    expect(fn () => app(MergeArtistsAction::class)->execute($admin, $artist, $artist))
        ->toThrow(ValidationException::class);
});

test('mass edit adds and removes tags across posts', function () {
    $admin = staff();
    $first = Post::factory()->create();
    $second = Post::factory()->create();

    app(UpdatePostTagsAction::class)->execute($admin, $first, ['1girl', 'solo']);
    app(UpdatePostTagsAction::class)->execute($admin, $second, ['1girl']);

    $affected = app(MassEditTagsAction::class)->execute($admin, [$first->id, $second->id], ['solo'], ['1girl']);

    expect($affected)->toBe(2)
        ->and($first->refresh()->tags_array)->toBe(['solo'])
        ->and($second->refresh()->tags_array)->toBe(['solo']);
});

test('the mass edit job reports progress and completes', function () {
    $admin = staff();
    $post = Post::factory()->create();

    $task = JobTask::query()->create([
        'user_id' => $admin->id,
        'type' => 'mass_edit_tags',
        'status' => JobTask::STATUS_PENDING,
        'progress' => 0,
    ]);

    app()->call([new MassEditTagsJob($task->id, $admin->id, [$post->id], ['solo'], []), 'handle']);

    expect($task->refresh()->progress)->toBe(100)
        ->and($task->status)->toBe('completed')
        ->and($post->refresh()->tags_array)->toBe(['solo']);
});
