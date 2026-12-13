<?php

use App\Jobs\RewriteTagArraysJob;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\Tags\PostTagArrays;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;

/**
 * B3 ревью 2026-12-12: переименование тега синхронно пересобирает
 * `posts.tags_array`/`tags_string` в той же транзакции (без окна, когда поиск
 * по новому имени пуст), гонка имени даёт валидацию, а не 500.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

function renameSyncTag(string $name, string $category = Tag::CATEGORY_GENERAL): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => str_replace('_', '-', $name),
        'category' => $category,
    ]);
}

test('renaming a tag rewrites post arrays synchronously', function () {
    Bus::fake([RewriteTagArraysJob::class]);

    $tag = renameSyncTag('old_name');
    $post = Post::factory()->create();
    $post->tags()->attach($tag->id);
    PostTagArrays::sync($post);

    $this->actingAs($this->admin)
        ->patch("/tags/{$tag->slug}", ['name' => 'new_name'])
        ->assertRedirect();

    // Без запуска джобы: поля уже канонические.
    expect($post->refresh()->tags_array)->toBe(['new_name'])
        ->and($post->tags_string)->toBe('new_name');

    Bus::assertDispatched(RewriteTagArraysJob::class);
});

test('changing a category re-sorts post arrays synchronously', function () {
    Bus::fake([RewriteTagArraysJob::class]);

    $artist = renameSyncTag('aaa_tag');
    $zzz = renameSyncTag('zzz_tag');

    $post = Post::factory()->create();
    $post->tags()->attach([$artist->id, $zzz->id]);
    PostTagArrays::sync($post);

    expect($post->refresh()->tags_array)->toBe(['aaa_tag', 'zzz_tag']);

    $this->actingAs($this->admin)
        ->patch("/tags/{$artist->slug}", ['category' => Tag::CATEGORY_ARTIST])
        ->assertRedirect();

    // artist (1) идёт после general (0) — порядок уже пересобран.
    expect($post->refresh()->tags_array)->toBe(['zzz_tag', 'aaa_tag'])
        ->and($post->tags_string)->toBe('zzz_tag aaa_tag');
});

test('renaming into a taken name returns a validation error, not a 500', function () {
    $tag = renameSyncTag('race_old');
    renameSyncTag('race_taken');

    // Гонка: между pre-check и UPDATE конкурент вставляет тег с тем же именем.
    Tag::updating(function (): void {
        Tag::withoutEvents(fn () => Tag::query()->create([
            'name' => 'race_new',
            'slug' => 'race-new-race',
            'category' => Tag::CATEGORY_GENERAL,
        ]));
    });

    try {
        $this->actingAs($this->admin)
            ->patch("/tags/{$tag->slug}", ['name' => 'race_new'])
            ->assertSessionHasErrors('name');
    } finally {
        Event::forget('eloquent.updating: '.Tag::class);
    }

    expect($tag->refresh()->name)->toBe('race_old');
});
