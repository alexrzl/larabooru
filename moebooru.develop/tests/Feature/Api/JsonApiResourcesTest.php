<?php

use App\Http\Resources\JsonApi\ArtistResource;
use App\Http\Resources\JsonApi\ArtistUrlResource;
use App\Http\Resources\JsonApi\CommentResource;
use App\Http\Resources\JsonApi\DmailResource;
use App\Http\Resources\JsonApi\DmailThreadResource;
use App\Http\Resources\JsonApi\FlaggedPostResource;
use App\Http\Resources\JsonApi\ForumPostResource;
use App\Http\Resources\JsonApi\ForumTopicResource;
use App\Http\Resources\JsonApi\JobTaskResource;
use App\Http\Resources\JsonApi\JsonApiCollection;
use App\Http\Resources\JsonApi\JsonApiResource;
use App\Http\Resources\JsonApi\ModerationActionResource;
use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\PoolPostResource;
use App\Http\Resources\JsonApi\PoolResource;
use App\Http\Resources\JsonApi\PostDetailResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\TagAliasResource;
use App\Http\Resources\JsonApi\TagImplicationResource;
use App\Http\Resources\JsonApi\TagResource;
use App\Http\Resources\JsonApi\UserProfileResource;
use App\Http\Resources\JsonApi\UserResource;
use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\FlaggedPostDetail;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\JobTask;
use App\Models\ModerationAction;
use App\Models\Note;
use App\Models\Pool;
use App\Models\PoolPost;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;

/**
 * AI-ФАЗА 5.1 — JSON:API-ресурсы (TZ_DEVELOPER.md 7.2, docs/ai-phase-05.md).
 */
function jsonApiDocument(JsonApiResource $resource, string $query = '', ?User $viewer = null): array
{
    $request = Request::create('/api/v1/resource'.$query, 'GET');

    if ($viewer !== null) {
        $request->setUserResolver(static fn (): User => $viewer);
    }

    return $resource->toResponse($request)->getData(true);
}

test('json api resource produces data type, id, attributes and relationships', function () {
    $post = Post::factory()->withTags(['1girl'])->create();
    $post->load('user');

    $document = jsonApiDocument(new PostDetailResource($post));

    expect($document['data']['type'])->toBe('posts')
        ->and($document['data']['id'])->toBe($post->ulid)
        ->and($document['data']['attributes'])->toHaveKeys(['ulid', 'rating', 'files', 'tags', 'created_at'])
        ->and($document['data']['relationships'])->toHaveKey('user')
        ->and($document['data']['relationships']['user']['data']['type'])->toBe('users');
});

test('json api responses use the vendor content type', function () {
    $response = (new TagResource(Tag::factory()->create()))
        ->toResponse(Request::create('/api/v1/tags', 'GET'));

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.api+json');
});

test('sparse fieldsets limit attributes and relationships', function () {
    $post = Post::factory()->withTags(['1girl'])->create();
    $post->load('user');

    $document = jsonApiDocument(new PostResource($post), '?fields[posts]=ulid,rating');

    expect(array_keys($document['data']['attributes']))->toBe(['ulid', 'rating'])
        ->and($document['data'])->not->toHaveKey('relationships');
});

test('include exposes related resources in the included section', function () {
    $post = Post::factory()->withTags(['1girl'])->create();
    $post->load('user');

    $document = jsonApiDocument(new PostResource($post), '?include=user');

    expect($document)->toHaveKey('included')
        ->and($document['included'][0]['type'])->toBe('users')
        ->and($document['included'][0]['id'])->toBe((string) $post->user_id)
        ->and($document['included'][0]['attributes'])->toHaveKey('name');
});

test('post resources expose media urls from post_files', function () {
    $post = Post::factory()->withFiles()->create();
    $post->load('files');

    $document = jsonApiDocument(new PostDetailResource($post));
    $attributes = $document['data']['attributes'];

    expect($attributes['preview_url'])->toContain('/media/previews/'.$post->md5)
        ->and($attributes['sample_url'])->toContain('-sample.webp')
        ->and($attributes['files']['original'])->toContain('/media/originals/')
        ->and($attributes['files']['frames'])->toBe([]);
});

test('tag resource returns cached related only on demand', function () {
    $tag = Tag::factory()->create(['cached_related' => [
        ['id' => 2, 'name' => 'cat_ears', 'category' => 'general', 'count' => 3],
    ]]);

    $plain = jsonApiDocument(new TagResource($tag));
    $withRelated = jsonApiDocument(new TagResource($tag), '?with_related=1');

    expect($plain['data']['attributes'])->not->toHaveKey('cached_related')
        ->and($withRelated['data']['attributes']['cached_related'])->toHaveCount(1)
        ->and($withRelated['data']['attributes']['cached_related'][0]['name'])->toBe('cat_ears');
});

test('user email is visible only to self and admins', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create();
    $stranger = User::factory()->create();

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $anonymous = jsonApiDocument(new UserResource($user));
    $self = jsonApiDocument(new UserResource($user), '', $user);
    $other = jsonApiDocument(new UserResource($user), '', $stranger);
    $byAdmin = jsonApiDocument(new UserResource($user), '', $admin);

    expect($anonymous['data']['attributes'])->not->toHaveKey('email')
        ->and($self['data']['attributes']['email'])->toBe($user->email)
        ->and($other['data']['attributes'])->not->toHaveKey('email')
        ->and($byAdmin['data']['attributes']['email'])->toBe($user->email);
});

test('json api collection paginates with meta and links', function () {
    Post::factory()->count(3)->create();

    $collection = new JsonApiCollection(Post::query()->paginate(2), PostResource::class);

    $document = $collection->toResponse(Request::create('/api/v1/posts', 'GET'))->getData(true);

    expect($document['data'])->toHaveCount(2)
        ->and($document['meta'])->toHaveKeys(['current_page', 'per_page', 'last_page', 'total'])
        ->and($document['meta']['total'])->toBe(3)
        ->and($document['links'])->toHaveKey('next');
});

test('every json api resource builds a document', function () {
    $cases = [
        UserResource::class => User::factory(),
        UserProfileResource::class => UserProfile::factory(),
        PostResource::class => Post::factory(),
        PostDetailResource::class => Post::factory(),
        TagResource::class => Tag::factory(),
        TagAliasResource::class => TagAlias::factory(),
        TagImplicationResource::class => TagImplication::factory(),
        ArtistResource::class => Artist::factory(),
        ArtistUrlResource::class => ArtistUrl::factory(),
        CommentResource::class => Comment::factory(),
        ForumTopicResource::class => ForumTopic::factory(),
        ForumPostResource::class => ForumPost::factory(),
        PoolResource::class => Pool::factory(),
        PoolPostResource::class => PoolPost::factory(),
        NoteResource::class => Note::factory(),
        DmailResource::class => Dmail::factory(),
        DmailThreadResource::class => DmailThread::factory(),
        JobTaskResource::class => JobTask::factory(),
        FlaggedPostResource::class => FlaggedPostDetail::factory(),
        ModerationActionResource::class => ModerationAction::factory(),
    ];

    foreach ($cases as $class => $factory) {
        $model = $factory->create();
        $resource = new $class($model);

        $document = jsonApiDocument($resource);

        expect($document['data']['type'])->toBe($resource->type())
            ->and($document['data']['id'])->not->toBe('')
            ->and($document['data']['attributes'])->toBeArray()
            ->and($document['data']['attributes'])->not->toBe([]);
    }

    expect($cases)->toHaveCount(20);
});

test('post file type constants match resource expectations', function () {
    $post = Post::factory()->withVideo()->create();
    $post->load('files');

    $types = $post->files->pluck('type')->all();

    expect($types)->toBe([
        PostFile::TYPE_ORIGINAL,
        PostFile::TYPE_PREVIEW,
        PostFile::TYPE_SAMPLE,
    ]);
});
