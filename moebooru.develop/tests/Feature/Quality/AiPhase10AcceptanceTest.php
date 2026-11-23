<?php

use App\Actions\Comments\StoreCommentAction;
use App\Actions\Notes\SaveNoteAction;
use App\Actions\Posts\UpdatePostTagsAction;
use App\Actions\Posts\VotePostAction;
use App\Events\CommentPosted;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 10 — приёмка: роли, структура JSON:API, `tags_array`,
 * делегирование нетривиальных действий в Actions, локализация.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function roleUser(string $role): User
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    if ($role !== 'guest') {
        $user->assignRole($role);
    }

    return $user;
}

test('guest is redirected and plain user is forbidden from admin pages', function () {
    $this->get('/admin/users')->assertRedirect('/login');

    // `/admin/users` — стафф-страница: модератор имеет `users.view`.
    $this->actingAs(roleUser('user'))->get('/admin/users')->assertForbidden();
    $this->actingAs(roleUser('moderator'))->get('/admin/users')->assertOk();
    $this->actingAs(roleUser('admin'))->get('/admin/users')->assertOk();

    // `/admin/settings` — только админ (`settings.update`).
    $this->actingAs(roleUser('moderator'))->get('/admin/settings')->assertForbidden();
    $this->actingAs(roleUser('admin'))->get('/admin/settings')->assertOk();
});

test('only staff can moderate content', function () {
    $other = Post::factory()->create();

    $this->actingAs(roleUser('user'))
        ->patch("/posts/{$other->ulid}", ['rating' => 'safe'])
        ->assertForbidden();

    $this->actingAs(roleUser('moderator'))
        ->patch("/posts/{$other->ulid}", ['rating' => 'questionable'])
        ->assertRedirect();

    expect($other->refresh()->rating)->toBe('questionable');
});

test('json api resources expose type and attributes', function () {
    $resource = new PostResource(Post::factory()->create());

    expect($resource->type())->toBe('posts')
        ->and($resource->resolve())->toHaveKeys(['ulid', 'rating', 'score', 'tags', 'preview_url']);
});

test('tags_array is stored as a text array and read back through eloquent', function () {
    $post = Post::factory()->create();

    app(UpdatePostTagsAction::class)->execute(
        User::factory()->create(),
        $post,
        ['1girl', 'cat_ears'],
    );

    $fresh = Post::query()->findOrFail($post->id);

    expect($fresh->tags_array)->toBe(['1girl', 'cat_ears'])
        ->and($fresh->tags_string)->toBe('1girl cat_ears');
});

test('controllers delegate non-trivial work to actions', function () {
    // Actions объявлены `final`, поэтому моком их не подменить: проверяем, что
    // контроллер действительно ссылается на Action, а не держит логику у себя.
    $delegations = [
        'app/Http/Controllers/CommentController.php' => StoreCommentAction::class,
        'app/Http/Controllers/PostController.php' => VotePostAction::class,
        'app/Http/Controllers/NoteController.php' => SaveNoteAction::class,
    ];

    foreach ($delegations as $file => $action) {
        $short = class_basename($action);
        $source = (string) file_get_contents(base_path($file));

        expect($source)->toContain($short);
    }
});

test('comment creation is observable through the broadcast event', function () {
    Event::fake([CommentPosted::class]);

    $post = Post::factory()->create();

    $this->actingAs(roleUser('user'))
        ->post("/posts/{$post->ulid}/comments", ['post_id' => $post->id, 'body' => 'hi'])
        ->assertRedirect();

    Event::assertDispatched(CommentPosted::class);
});

test('voting changes the score through the action', function () {
    $post = Post::factory()->create();

    $this->actingAs(roleUser('user'))
        ->post("/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertRedirect();

    expect($post->refresh()->score)->toBe(1);
});

test('localization keeps both languages in sync', function () {
    $ru = require base_path('lang/ru/common.php');
    $en = require base_path('lang/en/common.php');

    expect(array_keys($ru))->toEqualCanonicalizing(array_keys($en))
        ->and($ru['save'])->toBe('Сохранить')
        ->and($en['save'])->toBe('Save');
});
