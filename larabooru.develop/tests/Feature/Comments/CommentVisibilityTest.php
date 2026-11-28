<?php

use App\Actions\Comments\StoreCommentAction;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * B16 (+ §3.2 находка сверх ревью): комментарий нельзя оставить у поста,
 * который пользователь не видит, а веб-комментарий сохраняет IP.
 *
 * Проверка видимости живёт в `StoreCommentAction` — одной точке и для веба,
 * и для API; контроллеры её не дублируют.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function commentVisibilityUser(string $role = 'user'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function commentVisibilityPost(string $state, User $owner): Post
{
    return match ($state) {
        'private' => Post::factory()->private()->create(['user_id' => $owner->id]),
        'pending' => Post::factory()->pending()->create(['user_id' => $owner->id]),
    };
}

test('a stranger cannot comment on an invisible post via the web', function (string $state) {
    $owner = commentVisibilityUser();
    $stranger = commentVisibilityUser();
    $post = commentVisibilityPost($state, $owner);

    $this->actingAs($stranger)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'чужой пост'])
        ->assertForbidden();

    expect(Comment::query()->where('post_id', $post->id)->exists())->toBeFalse();
})->with(['private', 'pending']);

test('a stranger cannot comment on an invisible post via the api', function (string $state) {
    $owner = commentVisibilityUser();
    $stranger = commentVisibilityUser();
    $token = $stranger->createToken('tests', ['posts.write'])->plainTextToken;
    $post = commentVisibilityPost($state, $owner);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/comments", ['body' => 'чужой пост'])
        ->assertForbidden();

    expect(Comment::query()->where('post_id', $post->id)->exists())->toBeFalse();
})->with(['private', 'pending']);

test('the action itself rejects an invisible post', function () {
    $owner = commentVisibilityUser();
    $stranger = commentVisibilityUser();
    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    // Гейт внутри Action резолвит текущего пользователя — как в контроллерах.
    $this->actingAs($stranger);

    expect(fn () => app(StoreCommentAction::class)->execute($stranger, (int) $post->getKey(), 'в обход'))
        ->toThrow(AuthorizationException::class);

    expect(Comment::query()->where('post_id', $post->id)->exists())->toBeFalse();
});

test('the author can comment on their own private post', function () {
    $author = commentVisibilityUser();
    $post = Post::factory()->private()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'свой private'])
        ->assertRedirect();

    expect(Comment::query()->where('post_id', $post->id)->value('body'))->toBe('свой private');
});

test('the author can comment on their own pending post', function () {
    $author = commentVisibilityUser();
    $post = Post::factory()->pending()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'свой pending'])
        ->assertRedirect();

    expect(Comment::query()->where('post_id', $post->id)->value('body'))->toBe('свой pending');
});

test('the author can comment on their own private post via the api', function () {
    $author = commentVisibilityUser();
    $token = $author->createToken('tests', ['posts.write'])->plainTextToken;
    $post = Post::factory()->private()->create(['user_id' => $author->id]);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/comments", ['body' => 'свой private'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'свой private');

    expect(Comment::query()->where('post_id', $post->id)->value('user_id'))->toBe($author->id);
});

test('staff can comment on a pending post', function (string $role) {
    $owner = commentVisibilityUser();
    $staff = commentVisibilityUser($role);
    $post = Post::factory()->pending()->create(['user_id' => $owner->id]);

    $this->actingAs($staff)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'стафф может'])
        ->assertRedirect();

    expect(Comment::query()->where('post_id', $post->id)->value('user_id'))->toBe($staff->id);
})->with(['moderator', 'admin']);

test('the api enforces the same comment permission as the web', function () {
    // Токен с `posts.write` у пользователя без роли: маршрут пропустит его,
    // а гейт `create` (как в вебе) — нет.
    $user = User::factory()->create();
    $token = $user->createToken('tests', ['posts.write'])->plainTextToken;
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/comments", ['body' => 'без права'])
        ->assertForbidden();

    expect(Comment::query()->where('post_id', $post->id)->exists())->toBeFalse();
});

test('a web comment stores the client ip address', function () {
    $user = commentVisibilityUser();
    $post = Post::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
        ->actingAs($user)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'с ip'])
        ->assertRedirect();

    expect(Comment::query()->where('post_id', $post->id)->value('ip_addr'))->toBe('203.0.113.55');
});
