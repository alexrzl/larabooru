<?php

use App\Http\Requests\AddPostToPoolRequest;
use App\Http\Requests\StoreArtistRequest;
use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\StoreDmailRequest;
use App\Http\Requests\StoreFlagRequest;
use App\Http\Requests\StoreForumPostRequest;
use App\Http\Requests\StoreForumTopicRequest;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\StorePoolRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\StoreTagAliasRequest;
use App\Http\Requests\StoreTagImplicationRequest;
use App\Http\Requests\StoreTagRequest;
use App\Http\Requests\UpdateArtistRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Requests\UpdatePoolRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Requests\UpdateTagAliasRequest;
use App\Http\Requests\UpdateTagImplicationRequest;
use App\Http\Requests\UpdateTagRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Http\Requests\UpdateUserSettingsRequest;
use App\Http\Requests\VotePostRequest;
use App\Models\Artist;
use App\Models\Comment;
use App\Models\DmailThread;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

/**
 * AI-ФАЗА 5.2 — FormRequests: валидный и невалидный вход, авторизация
 * (docs/ai-phase-05.md).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->user = tap(User::factory()->create())->assignRole('user');
    $this->moderator = tap(User::factory()->create())->assignRole('moderator');
});

/**
 * Заменяет параметры маршрута (`{post}`, `{tag}`, …) на модели — то же, что делает
 * `SubstituteBindings` в реальных группах маршрутов, но только для тестового маршрута.
 */
function bindRequestRouteParameters(Illuminate\Routing\Route $route): void
{
    $models = [
        'post' => Post::class,
        'tag' => Tag::class,
        'tag_alias' => TagAlias::class,
        'tag_implication' => TagImplication::class,
        'artist' => Artist::class,
        'comment' => Comment::class,
        'pool' => Pool::class,
        'note' => Note::class,
    ];

    foreach ($models as $name => $class) {
        $value = $route->parameter($name);

        if ($value !== null && ! $value instanceof $class) {
            $route->setParameter($name, $class::query()->findOrFail($value));
        }
    }
}

/**
 * Регистрирует маршрут, который резолвит указанный FormRequest:
 * `validateResolved()` выполняет `authorize()` и `rules()` (как в контроллере),
 * а ответом возвращаются провалидированные данные.
 */
function registerRequestRoute(string $uri, string $requestClass): void
{
    Route::post($uri, static function (Request $request) use ($requestClass) {
        $route = $request->route();

        if ($route instanceof Illuminate\Routing\Route) {
            bindRequestRouteParameters($route);
        }

        /** @var FormRequest $form */
        $form = $requestClass::createFrom($request);
        $form->setContainer(app());
        $form->setRedirector(app('redirect'));
        $form->validateResolved();

        // Файлы в JSON не сериализуются — отдаём их исходные имена.
        return response()->json(
            collect($form->validated())
                ->map(fn ($value) => $value instanceof UploadedFile ? $value->getClientOriginalName() : $value)
                ->all(),
        );
    });
}

/** Снимает аутентификацию, установленную `actingAs()`: проверки «гость получает 403». */
function logout(): void
{
    app('auth')->forgetGuards();
}

test('store post request validates file, rating and visibility', function () {
    registerRequestRoute('/t/posts', StorePostRequest::class);

    $this->actingAs($this->user)
        ->post('/t/posts', [], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    $this->actingAs($this->user)
        ->post('/t/posts', [
            'file' => UploadedFile::fake()->image('a.png'),
            'rating' => 'nope',
        ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('rating');

    $this->actingAs($this->user)
        ->post('/t/posts', [
            'file' => UploadedFile::fake()->image('b.png'),
            'visibility' => 'secret',
        ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('visibility');

    logout();

    $this->postJson('/t/posts', [
        'file' => UploadedFile::fake()->image('c.png'),
    ])->assertStatus(403);
});

test('store post request accepts a valid image', function () {
    registerRequestRoute('/t/posts', StorePostRequest::class);

    $this->actingAs($this->user)
        ->post('/t/posts', [
            'file' => UploadedFile::fake()->image('valid.png', 640, 480),
            'tags' => '1girl cat_ears',
            'source' => 'https://example.com/art',
            'rating' => 'safe',
            'visibility' => 'public',
        ], ['Accept' => 'application/json'])
        ->assertOk();
});

test('update post request requires ownership and valid visibility', function () {
    registerRequestRoute('/t/posts/{post}', UpdatePostRequest::class);

    $post = Post::factory()->create(['user_id' => $this->user->id]);

    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $this->actingAs($this->user)
        ->postJson('/t/posts/'.$post->id, ['visibility' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('visibility');

    $this->actingAs($this->user)
        ->postJson('/t/posts/'.$post->id, ['visibility' => 'private', 'source' => 'https://example.com'])
        ->assertOk();

    $this->actingAs($stranger)
        ->postJson('/t/posts/'.$post->id, ['visibility' => 'public'])
        ->assertStatus(403);
});

test('store tag request normalizes names and needs tag management rights', function () {
    registerRequestRoute('/t/tags', StoreTagRequest::class);

    $this->actingAs($this->user)
        ->postJson('/t/tags', ['name' => 'cat_ears', 'category' => 'general'])
        ->assertStatus(403);

    // `prepareForValidation` приводит имя к формату БД (ADR-0010) до валидации.
    $this->actingAs($this->moderator)
        ->postJson('/t/tags', ['name' => 'Cat Ears', 'category' => 'general'])
        ->assertOk()
        ->assertJsonPath('name', 'cat_ears');

    Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);

    $this->actingAs($this->moderator)
        ->postJson('/t/tags', ['name' => 'cat_ears', 'category' => 'general'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    $this->actingAs($this->moderator)
        ->postJson('/t/tags', ['name' => 'new_tag', 'category' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('category');
});

test('update tag request ignores the current name in uniqueness', function () {
    registerRequestRoute('/t/tags/{tag}', UpdateTagRequest::class);

    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);

    $this->actingAs($this->moderator)
        ->postJson('/t/tags/'.$tag->id, ['name' => 'cat_ears', 'category' => 'character'])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/tags/'.$tag->id, ['category' => 'general'])
        ->assertStatus(403);
});

test('tag alias and implication requests split manage and approve rights', function () {
    registerRequestRoute('/t/tag-aliases', StoreTagAliasRequest::class);
    registerRequestRoute('/t/tag-implications', StoreTagImplicationRequest::class);

    $target = Tag::factory()->create(['name' => 'target_tag', 'slug' => 'target-tag']);
    $predicate = Tag::factory()->create(['name' => 'predicate_tag', 'slug' => 'predicate-tag']);

    $this->actingAs($this->user)
        ->postJson('/t/tag-aliases', ['name' => 'alias_tag', 'alias_id' => $target->id])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/tag-implications', ['predicate_id' => $predicate->id, 'consequent_id' => $predicate->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('consequent_id');

    $this->actingAs($this->user)
        ->postJson('/t/tag-implications', ['predicate_id' => $predicate->id, 'consequent_id' => $target->id])
        ->assertOk();
});

test('update tag alias and implication requests require approve rights', function () {
    registerRequestRoute('/t/tag-aliases/{tag_alias}', UpdateTagAliasRequest::class);
    registerRequestRoute('/t/tag-implications/{tag_implication}', UpdateTagImplicationRequest::class);

    $alias = TagAlias::factory()->create();
    $implication = TagImplication::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/tag-aliases/'.$alias->id, ['is_pending' => false])
        ->assertStatus(403);

    $this->actingAs($this->moderator)
        ->postJson('/t/tag-aliases/'.$alias->id, ['is_pending' => false])
        ->assertOk();

    $this->actingAs($this->moderator)
        ->postJson('/t/tag-implications/'.$implication->id, ['is_pending' => false])
        ->assertOk();
});

test('artist requests require artist management rights and validate urls', function () {
    registerRequestRoute('/t/artists', StoreArtistRequest::class);
    registerRequestRoute('/t/artists/{artist}', UpdateArtistRequest::class);

    $this->actingAs($this->user)
        ->postJson('/t/artists', ['name' => 'Some Artist'])
        ->assertStatus(403);

    $this->actingAs($this->moderator)
        ->postJson('/t/artists', ['name' => 'Some Artist', 'urls' => ['not-a-url']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('urls.0');

    $this->actingAs($this->moderator)
        ->postJson('/t/artists', ['name' => 'Some Artist', 'urls' => ['https://example.com']])
        ->assertOk();

    $artist = Artist::factory()->create();

    $this->actingAs($this->moderator)
        ->postJson('/t/artists/'.$artist->id, ['name' => 'Renamed Artist'])
        ->assertOk();
});

test('comment requests validate body and authorship', function () {
    registerRequestRoute('/t/comments', StoreCommentRequest::class);
    registerRequestRoute('/t/comments/{comment}', UpdateCommentRequest::class);

    $post = Post::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/comments', ['post_id' => $post->id, 'body' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors('body');

    $this->actingAs($this->user)
        ->postJson('/t/comments', ['post_id' => 999999, 'body' => 'Привет'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('post_id');

    $this->actingAs($this->user)
        ->postJson('/t/comments', ['post_id' => $post->id, 'body' => 'Привет'])
        ->assertOk();

    $comment = Comment::factory()->create(['user_id' => $this->user->id, 'post_id' => $post->id]);

    $this->actingAs($this->user)
        ->postJson('/t/comments/'.$comment->id, ['body' => 'Обновлено'])
        ->assertOk();

    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $this->actingAs($stranger)
        ->postJson('/t/comments/'.$comment->id, ['body' => 'Чужое'])
        ->assertStatus(403);
});

test('forum requests validate title, topic and body', function () {
    registerRequestRoute('/t/forum-topics', StoreForumTopicRequest::class);
    registerRequestRoute('/t/forum-posts', StoreForumPostRequest::class);

    $this->actingAs($this->user)
        ->postJson('/t/forum-topics', ['title' => 'ab', 'body' => 'text'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('title');

    $this->actingAs($this->user)
        ->postJson('/t/forum-topics', ['title' => 'Обсуждение', 'body' => 'Первое сообщение'])
        ->assertOk();

    $topic = ForumTopic::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/forum-posts', ['topic_id' => 999999, 'body' => 'Ответ'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('topic_id');

    $this->actingAs($this->user)
        ->postJson('/t/forum-posts', ['topic_id' => $topic->id, 'body' => 'Ответ'])
        ->assertOk();
});

test('pool requests validate posts and prevent duplicates', function () {
    registerRequestRoute('/t/pools', StorePoolRequest::class);
    registerRequestRoute('/t/pools/{pool}', UpdatePoolRequest::class);
    registerRequestRoute('/t/pools/{pool}/posts', AddPostToPoolRequest::class);

    $post = Post::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/pools', ['name' => 'Мой пул', 'post_ids' => [999999]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('post_ids.0');

    $this->actingAs($this->user)
        ->postJson('/t/pools', ['name' => 'Мой пул', 'post_ids' => [$post->id]])
        ->assertOk();

    $pool = Pool::factory()->create(['user_id' => $this->user->id]);
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->actingAs($this->user)
        ->postJson('/t/pools/'.$pool->id.'/posts', ['post_id' => $post->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('post_id');

    $other = Post::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/pools/'.$pool->id.'/posts', ['post_id' => $other->id, 'sequence' => 2])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/pools/'.$pool->id, ['description' => 'Описание'])
        ->assertOk();
});

test('note requests validate geometry per type', function () {
    registerRequestRoute('/t/notes', StoreNoteRequest::class);
    registerRequestRoute('/t/notes/{note}', UpdateNoteRequest::class);

    $post = Post::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/notes', [
            'post_id' => $post->id,
            'type' => Note::TYPE_RECTANGLE,
            'geometry' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.8, 'h' => 0.1],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('geometry');

    $this->actingAs($this->user)
        ->postJson('/t/notes', [
            'post_id' => $post->id,
            'type' => Note::TYPE_RECTANGLE,
            'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.3, 'h' => 0.2],
            'body' => 'Текст',
        ])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/notes', [
            'post_id' => $post->id,
            'type' => Note::TYPE_POLYGON,
            'geometry' => ['points' => [[0.1, 0.1], [0.2, 0.2]]],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('geometry');

    $this->actingAs($this->user)
        ->postJson('/t/notes', [
            'post_id' => $post->id,
            'type' => Note::TYPE_LINK,
            'geometry' => ['from' => [0.1, 0.2], 'to' => [0.4, 0.5]],
        ])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/notes', [
            'post_id' => $post->id,
            'type' => 'circle',
            'geometry' => ['x' => 0.5, 'y' => 0.5],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('type');

    $note = Note::factory()->create([
        'user_id' => $this->user->id,
        'post_id' => $post->id,
        'type' => Note::TYPE_POINT,
        'geometry' => ['x' => 0.5, 'y' => 0.5],
    ]);

    $this->actingAs($this->user)
        ->postJson('/t/notes/'.$note->id, ['body' => 'Обновлено'])
        ->assertOk();
});

test('dmail request supports new messages and thread replies', function () {
    registerRequestRoute('/t/dmails', StoreDmailRequest::class);

    $recipient = User::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/dmails', ['to_id' => $recipient->id, 'body' => 'Без темы'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('subject');

    $this->actingAs($this->user)
        ->postJson('/t/dmails', [
            'to_id' => $recipient->id,
            'subject' => 'Привет',
            'body' => 'Текст письма',
        ])
        ->assertOk();

    $thread = DmailThread::factory()->create();

    $this->actingAs($this->user)
        ->postJson('/t/dmails', ['thread_id' => $thread->id, 'body' => 'Ответ в цепочку'])
        ->assertOk();

    logout();

    $this->postJson('/t/dmails', ['body' => 'Гость'])
        ->assertStatus(403);
});

test('user settings and profile requests validate ranges and lengths', function () {
    registerRequestRoute('/t/user-settings', UpdateUserSettingsRequest::class);
    registerRequestRoute('/t/user-profile', UpdateUserProfileRequest::class);

    $this->actingAs($this->user)
        ->postJson('/t/user-settings', ['per_page' => 5])
        ->assertStatus(422)
        ->assertJsonValidationErrors('per_page');

    $this->actingAs($this->user)
        ->postJson('/t/user-settings', ['default_image_size' => 'huge'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('default_image_size');

    $this->actingAs($this->user)
        ->postJson('/t/user-settings', ['per_page' => 50, 'show_samples' => false, 'comment_filter' => 'spoiler'])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/user-profile', ['bio' => str_repeat('a', 1001)])
        ->assertStatus(422)
        ->assertJsonValidationErrors('bio');

    $this->actingAs($this->user)
        ->postJson('/t/user-profile', ['bio' => 'Короткая биография'])
        ->assertOk();

    logout();

    $this->postJson('/t/user-settings', ['per_page' => 20])
        ->assertStatus(403);
});

test('vote and flag requests validate score and reason', function () {
    registerRequestRoute('/t/posts/{post}/vote', VotePostRequest::class);
    registerRequestRoute('/t/flags', StoreFlagRequest::class);

    $post = Post::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)
        ->postJson('/t/posts/'.$post->id.'/vote', ['score' => 0])
        ->assertStatus(422)
        ->assertJsonValidationErrors('score');

    $this->actingAs($this->user)
        ->postJson('/t/posts/'.$post->id.'/vote', ['score' => 1])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/posts/'.$post->id.'/vote', ['score' => -1])
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson('/t/flags', ['post_id' => $post->id, 'reason' => 'ab'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    $this->actingAs($this->user)
        ->postJson('/t/flags', ['post_id' => $post->id, 'reason' => 'Нарушает правила'])
        ->assertOk();

    logout();

    $this->postJson('/t/flags', ['post_id' => $post->id, 'reason' => 'Нарушает правила'])
        ->assertStatus(403);
});
