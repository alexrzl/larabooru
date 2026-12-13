<?php

use App\Actions\Posts\UpdatePostTagsAction;
use App\Jobs\ApplyTagAliasJob;
use App\Jobs\ApplyTagImplicationJob;
use App\Jobs\RewriteTagArraysJob;
use App\Models\Post;
use App\Models\PostTagHistory;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use App\Services\Tags\TagResolverService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

/**
 * AI-Фаза 6 — конвейер тегов: резолвер, `UpdatePostTagsAction`, переименование,
 * одобрение алиасов и импликаций.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function tag(string $name, string $category = Tag::CATEGORY_GENERAL): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => Tag::generateUniqueSlug($name),
        'category' => $category,
    ]);
}

function poster(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

test('names are normalized to the storage format', function () {
    $resolver = app(TagResolverService::class);

    expect($resolver->normalizeName('  Cat Ears  '))->toBe('cat_ears')
        ->and($resolver->normalizeName('BL'))->toBe('bl')
        ->and($resolver->normalizeName(''))->toBe('');
});

test('aliases are resolved and solved recursively', function () {
    $catEars = tag('cat_ears');
    $neko = tag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $catEars->id, 'is_pending' => false]);
    TagAlias::query()->create(['name' => 'cat_ears', 'alias_id' => $neko->id, 'is_pending' => false]);

    expect(fn () => app(TagResolverService::class)->resolve(['Nekomimi']))
        ->toThrow(ValidationException::class);
});

test('pending aliases are ignored by the resolver', function () {
    $target = tag('cat_ears');
    tag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => true]);

    expect(app(TagResolverService::class)->resolve(['nekomimi']))->toBe(['nekomimi']);
});

test('implications are transitive', function () {
    $a = tag('a_test');
    $b = tag('b_test');
    $c = tag('c_test');

    TagImplication::query()->create(['predicate_id' => $a->id, 'consequent_id' => $b->id, 'is_pending' => false]);
    TagImplication::query()->create(['predicate_id' => $b->id, 'consequent_id' => $c->id, 'is_pending' => false]);
    TagImplication::query()->create(['predicate_id' => $a->id, 'consequent_id' => $c->id, 'is_pending' => true]);

    $ids = app(TagResolverService::class)->applyImplications([$a->id]);

    expect($ids)->toContain($a->id, $b->id, $c->id)->toHaveCount(3);
});

test('setting tags fills canonical arrays, links and history', function () {
    $user = poster();
    $post = Post::factory()->create();

    app(UpdatePostTagsAction::class)->execute($user, $post, ['Original', '1girl', 'cat ears']);

    $post->refresh();

    expect($post->tags_array)->toBe(['1girl', 'cat_ears', 'original'])
        ->and($post->tags_string)->toBe('1girl cat_ears original')
        ->and($post->tags()->count())->toBe(3);

    $history = PostTagHistory::query()->where('post_id', $post->id)->firstOrFail();

    expect($history->user_id)->toBe($user->id)
        ->and($history->tags_after)->toBe(['1girl', 'cat_ears', 'original']);
});

test('setting the same tags twice writes no extra history row', function () {
    $user = poster();
    $post = Post::factory()->create();
    $action = app(UpdatePostTagsAction::class);

    $action->execute($user, $post, ['1girl']);
    $action->execute($user, $post, ['1girl']);

    expect(PostTagHistory::query()->where('post_id', $post->id)->count())->toBe(1);
});

test('renaming a tag rewrites denormalized arrays', function () {
    Bus::fake([RewriteTagArraysJob::class]);

    $admin = tap(User::factory()->create())->assignRole('admin');
    $post = Post::factory()->create();
    $tag = tag('old_name');

    $post->tags()->attach($tag->id);
    $post->forceFill(['tags_array' => ['old_name'], 'tags_string' => 'old_name'])->save();

    $this->actingAs($admin)
        ->patch("/tags/{$tag->slug}", ['name' => 'New Name', 'category' => Tag::CATEGORY_GENERAL])
        ->assertRedirect();

    expect($tag->refresh()->name)->toBe('new_name');

    Bus::assertDispatched(RewriteTagArraysJob::class);

    // B3 ревью 2026-12-12: `tags_array` обновляется синхронно в действии,
    // ещё до запуска джобы (она осталась для кэша/бэкстопа).
    expect($post->refresh()->tags_array)->toBe(['new_name']);

    (new RewriteTagArraysJob($tag->id))->handle();

    expect($post->refresh()->tags_array)->toBe(['new_name']);
});

test('approving an alias moves existing posts to the target tag', function () {
    Bus::fake([ApplyTagAliasJob::class]);

    $admin = tap(User::factory()->create())->assignRole('admin');
    $post = Post::factory()->create();
    $source = tag('nekomimi');
    $target = tag('cat_ears');

    $post->tags()->attach($source->id);
    $post->forceFill(['tags_array' => ['nekomimi'], 'tags_string' => 'nekomimi'])->save();

    $alias = TagAlias::query()->create([
        'name' => 'nekomimi',
        'alias_id' => $target->id,
        'is_pending' => true,
        'creator_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->patch("/tag-aliases/{$alias->id}/approve")
        ->assertRedirect();

    expect($alias->refresh()->is_pending)->toBeFalse();

    Bus::assertDispatched(ApplyTagAliasJob::class);

    app()->call([new ApplyTagAliasJob($alias->id), 'handle']);

    expect($post->refresh()->tags_array)->toBe(['cat_ears'])
        ->and($post->tags()->pluck('tags.name')->all())->toBe(['cat_ears']);
});

test('approving an implication adds the consequent to existing posts', function () {
    Bus::fake([ApplyTagImplicationJob::class]);

    $admin = tap(User::factory()->create())->assignRole('admin');
    $post = Post::factory()->create();
    $predicate = tag('1girl');
    $consequent = tag('solo');

    $post->tags()->attach($predicate->id);
    $post->forceFill(['tags_array' => ['1girl'], 'tags_string' => '1girl'])->save();

    $implication = TagImplication::query()->create([
        'predicate_id' => $predicate->id,
        'consequent_id' => $consequent->id,
        'is_pending' => true,
        'creator_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->patch("/tag-implications/{$implication->id}/approve")
        ->assertRedirect();

    app()->call([new ApplyTagImplicationJob($implication->id), 'handle']);

    expect($post->refresh()->tags_array)->toBe(['1girl', 'solo']);
});

test('editing a post applies tags through the single entry point', function () {
    $user = poster();
    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->patch("/posts/{$post->ulid}", ['tags' => 'cat_ears 1girl', 'rating' => Post::RATING_SAFE])
        ->assertRedirect();

    expect($post->refresh()->tags_array)->toBe(['1girl', 'cat_ears'])
        ->and($post->rating)->toBe(Post::RATING_SAFE);
});

test('duplicate normalized names create a single tag', function () {
    $user = poster();
    $post = Post::factory()->create(['user_id' => $user->id]);

    app(UpdatePostTagsAction::class)->execute($user, $post, ['Cat Ears', ' cat   ears ']);

    expect(Tag::query()->where('name', 'cat_ears')->count())->toBe(1)
        ->and($post->refresh()->tags_array)->toBe(['cat_ears']);
});

test('tag history keeps the real previous state even with a stale model', function () {
    $user = poster();
    $post = Post::factory()->create(['user_id' => $user->id]);
    $action = app(UpdatePostTagsAction::class);

    $action->execute($user, $post, ['alpha']);

    // B7: «до» читается под блокировкой из БД, а не из переданной модели.
    $stale = Post::query()->findOrFail($post->getKey());
    $action->execute($user, $stale, ['beta']);

    $history = PostTagHistory::query()->latest('id')->first();

    expect($history->tags_before)->toBe(['alpha'])
        ->and($history->tags_after)->toBe(['beta'])
        ->and($post->refresh()->tags_array)->toBe(['beta']);
});
