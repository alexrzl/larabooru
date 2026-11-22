<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — Comments API.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function commenter(string $email = 'c@example.com'): array
{
    $user = User::factory()->create(['email' => $email, 'password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['posts.read', 'posts.write'])->plainTextToken];
}

test('comments of a post are public', function () {
    $post = Post::factory()->create();
    Comment::factory()->count(2)->create(['post_id' => $post->id]);

    $this->getJson("/api/v1/posts/{$post->ulid}/comments")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('a token holder can post a comment', function () {
    [$user, $token] = commenter();
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/comments", ['body' => 'nice art'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'nice art');

    expect(Comment::query()->where('post_id', $post->id)->count())->toBe(1);
});

test('the author can delete the comment', function () {
    [$user, $token] = commenter();
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);

    $this->withToken($token)->deleteJson("/api/v1/comments/{$comment->ulid}")->assertNoContent();

    expect(Comment::query()->whereKey($comment->id)->exists())->toBeFalse();
});

test('a stranger cannot delete someone else comment', function () {
    [, $token] = commenter();
    [$other] = commenter('other@example.com');
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $other->id]);

    $this->withToken($token)->deleteJson("/api/v1/comments/{$comment->ulid}")->assertForbidden();
});
