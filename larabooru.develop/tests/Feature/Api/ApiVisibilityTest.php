<?php

use App\Models\Comment;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Д3, С8, С10 пост-ревью 2026-11-23: видимость постов и пулов в API v1.
 *
 * Раньше под-ресурсы (комментарии, заметки, история версий) и пулы отдавались
 * без проверок, а `API_PUBLIC_READ` закрывал только два маршрута.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** @return array{0: User, 1: string} */
function visibilityUser(string $email, string $role = 'user'): array
{
    $user = User::factory()->create(['email' => $email, 'password' => Hash::make('secret-password')]);
    $user->assignRole($role);

    return [$user, $user->createToken('tests', ['posts.read', 'posts.write', 'notes.write'])->plainTextToken];
}

test('comments of a private post are hidden from strangers', function () {
    [$owner] = visibilityUser('vis-owner@example.com');
    [, $strangerToken] = visibilityUser('vis-stranger@example.com');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    Comment::factory()->create(['post_id' => $post->id]);

    $this->getJson("/api/v1/posts/{$post->ulid}/comments")->assertForbidden();
    $this->withToken($strangerToken)->getJson("/api/v1/posts/{$post->ulid}/comments")->assertForbidden();
});

test('comments of a private post are visible to its author and to staff', function () {
    [$owner, $ownerToken] = visibilityUser('vis-owner2@example.com');
    [, $moderatorToken] = visibilityUser('vis-mod@example.com', 'moderator');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    Comment::factory()->create(['post_id' => $post->id]);

    // Права автора и стаффа работают только если токен разрешён на read-маршруте
    // (middleware `ResolveOptionalApiUser`) — это и проверяем.
    $this->withToken($ownerToken)->getJson("/api/v1/posts/{$post->ulid}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withToken($moderatorToken)->getJson("/api/v1/posts/{$post->ulid}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('spam comments are hidden from regular viewers and shown to staff', function () {
    [, $moderatorToken] = visibilityUser('vis-mod2@example.com', 'moderator');

    $post = Post::factory()->create();
    Comment::factory()->create(['post_id' => $post->id, 'is_spam' => false]);
    Comment::factory()->create(['post_id' => $post->id, 'is_spam' => true]);

    $this->getJson("/api/v1/posts/{$post->ulid}/comments")->assertOk()->assertJsonCount(1, 'data');

    $this->withToken($moderatorToken)->getJson("/api/v1/posts/{$post->ulid}/comments")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('notes and note history of a private post are hidden from strangers', function () {
    [$owner] = visibilityUser('vis-owner3@example.com');
    [, $strangerToken] = visibilityUser('vis-stranger3@example.com');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    $note = Note::factory()->create(['post_id' => $post->id, 'is_active' => true]);
    NoteVersion::query()->create([
        'note_id' => $note->id,
        'version' => 1,
        'geometry' => ['x' => 0.1, 'y' => 0.1],
        'body' => 'translation',
    ]);

    $this->getJson("/api/v1/posts/{$post->ulid}/notes")->assertForbidden();
    $this->getJson("/api/v1/notes/{$note->ulid}/versions")->assertForbidden();
    $this->withToken($strangerToken)->getJson("/api/v1/notes/{$note->ulid}/versions")->assertForbidden();
});

test('a note cannot be added to a post the user cannot see', function () {
    [$owner] = visibilityUser('vis-owner4@example.com');
    [, $strangerToken] = visibilityUser('vis-stranger4@example.com');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    $this->withToken($strangerToken)->postJson("/api/v1/posts/{$post->ulid}/notes", [
        'type' => 'rectangle',
        'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
        'body' => 'translation',
    ])->assertForbidden();
});

test('private pools are absent from the list and closed to strangers', function () {
    [$owner] = visibilityUser('vis-pool-owner@example.com');
    [, $strangerToken] = visibilityUser('vis-pool-stranger@example.com');

    Pool::factory()->create();
    $private = Pool::factory()->private()->create(['user_id' => $owner->id]);

    $this->getJson('/api/v1/pools')->assertOk()->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/pools/{$private->ulid}")->assertForbidden();
    $this->withToken($strangerToken)->getJson("/api/v1/pools/{$private->ulid}")->assertForbidden();
});

test('a pool never reveals posts the viewer cannot see', function () {
    [$owner, $ownerToken] = visibilityUser('vis-pool-owner2@example.com');

    $pool = Pool::factory()->create(['user_id' => $owner->id]);
    $public = Post::factory()->create();
    $private = Post::factory()->private()->create(['user_id' => $owner->id]);

    $pool->posts()->attach($public->id, ['sequence' => 1]);
    $pool->posts()->attach($private->id, ['sequence' => 2]);

    $this->getJson("/api/v1/pools/{$pool->ulid}")
        ->assertOk()
        ->assertJsonCount(1, 'data.posts')
        ->assertJsonPath('data.posts.0.ulid', $public->ulid);

    $this->withToken($ownerToken)->getJson("/api/v1/pools/{$pool->ulid}")
        ->assertOk()
        ->assertJsonCount(2, 'data.posts');
});

test('voting on a private post is forbidden even with a write token', function () {
    [$owner] = visibilityUser('vis-vote-owner@example.com');
    [, $strangerToken] = visibilityUser('vis-vote-stranger@example.com');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    $this->withToken($strangerToken)->postJson("/api/v1/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertForbidden();

    expect($post->refresh()->score)->toBe(0);
});

test('favoriting and flagging a private post are forbidden for strangers', function () {
    [$owner] = visibilityUser('vis-fav-owner@example.com');
    [, $strangerToken] = visibilityUser('vis-fav-stranger@example.com');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    $this->withToken($strangerToken)->postJson("/api/v1/posts/{$post->ulid}/favorite")->assertForbidden();
    $this->withToken($strangerToken)->postJson("/api/v1/posts/{$post->ulid}/flag", ['reason' => 'spam'])
        ->assertForbidden();

    expect($post->refresh()->favorites_count)->toBe(0);
});

test('public reads can be closed with the api.public_read flag', function () {
    config(['api.public_read' => false]);

    $user = User::factory()->create();
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;

    $post = Post::factory()->create();

    // B6 ревью 2026-12-12: флаг закрывает ВСЁ чтение (middleware в группе `api`),
    // а не только `posts/search`, `tags/autocomplete`, `tags/resolve`.
    $this->getJson('/api/v1/posts')->assertUnauthorized();
    $this->getJson('/api/v1/pools')->assertUnauthorized();
    $this->getJson('/api/v1/tags')->assertUnauthorized();
    $this->getJson('/api/v1/artists')->assertUnauthorized();
    $this->getJson('/api/v1/forum_topics')->assertUnauthorized();
    $this->getJson('/api/v1/openapi.json')->assertUnauthorized();
    $this->getJson("/api/v1/posts/{$post->ulid}/comments")->assertUnauthorized();
    $this->getJson("/api/v1/posts/{$post->ulid}/notes")->assertUnauthorized();

    $this->withToken($token)->getJson('/api/v1/posts')->assertOk();
    $this->withToken($token)->getJson('/api/v1/tags')->assertOk();
});
