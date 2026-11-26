<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Ответы на комментарии: связь с родителем, один уровень вложенности,
 * уведомление автору (БД) и личное сообщение (DMail).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function replyTestUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('reply stores parent and notifies the parent author', function () {
    $author = replyTestUser();
    $replier = replyTestUser();
    $post = Post::factory()->create(['user_id' => $author->id]);

    $parent = Comment::factory()->create([
        'post_id' => $post->id,
        'user_id' => $author->id,
        'body' => 'исходный комментарий',
    ]);

    $this->actingAs($replier)
        ->post("/posts/{$post->ulid}/comments", [
            'body' => 'это ответ',
            'parent_ulid' => $parent->ulid,
        ])
        ->assertRedirect();

    $reply = Comment::query()->where('body', 'это ответ')->firstOrFail();

    expect($reply->parent_id)->toBe($parent->id);
    expect($author->notifications()->count())->toBe(1);
    expect($author->notifications()->first()?->data['type'] ?? null)->toBe('comment_reply');
    expect($replier->notifications()->count())->toBe(0);
});

test('reply to a reply is attached to the root comment', function () {
    $author = replyTestUser();
    $replier = replyTestUser();
    $post = Post::factory()->create(['user_id' => $author->id]);

    $root = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $author->id]);
    $firstReply = Comment::factory()->create([
        'post_id' => $post->id,
        'user_id' => $replier->id,
        'parent_id' => $root->id,
    ]);

    $this->actingAs($replier)
        ->post("/posts/{$post->ulid}/comments", [
            'body' => 'ответ на ответ',
            'parent_ulid' => $firstReply->ulid,
        ])
        ->assertRedirect();

    $reply = Comment::query()->where('body', 'ответ на ответ')->firstOrFail();

    expect($reply->parent_id)->toBe($root->id);
});

test('reply to a comment from another post is rejected', function () {
    $user = replyTestUser();
    $post = Post::factory()->create();
    $otherPost = Post::factory()->create();
    $foreign = Comment::factory()->create(['post_id' => $otherPost->id]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/comments", [
            'body' => 'чужой родитель',
            'parent_ulid' => $foreign->ulid,
        ])
        ->assertSessionHasErrors('parent_ulid');

    expect(Comment::query()->where('body', 'чужой родитель')->exists())->toBeFalse();
});

test('self reply does not notify and does not create a dmail', function () {
    $user = replyTestUser();
    $post = Post::factory()->create(['user_id' => $user->id]);
    $parent = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/comments", [
            'body' => 'сам себе',
            'parent_ulid' => $parent->ulid,
        ])
        ->assertRedirect();

    expect($user->notifications()->count())->toBe(0);
    expect(DB::table('dmails')->count())->toBe(0);
});
