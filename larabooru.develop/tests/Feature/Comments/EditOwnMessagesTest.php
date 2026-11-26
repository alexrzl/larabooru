<?php

use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Правка своих сообщений: комментарии и отправленные DMail.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function editTestUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('author edits own comment and edited_at is set', function () {
    $author = editTestUser();
    $post = Post::factory()->create(['user_id' => $author->id]);
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'старый']);

    $this->actingAs($author)
        ->patch("/comments/{$comment->ulid}", ['body' => 'новый текст'])
        ->assertRedirect();

    $comment->refresh();

    expect($comment->body)->toBe('новый текст');
    expect($comment->edited_at)->not->toBeNull();
});

test('other user cannot edit a comment', function () {
    $author = editTestUser();
    $stranger = editTestUser();
    $post = Post::factory()->create(['user_id' => $author->id]);
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'старый']);

    $this->actingAs($stranger)
        ->patch("/comments/{$comment->ulid}", ['body' => 'подмена'])
        ->assertForbidden();

    expect($comment->fresh()->body)->toBe('старый');
});

test('author edits own sent dmail and edited_at is set', function () {
    $sender = editTestUser();
    $recipient = editTestUser();

    $thread = DmailThread::query()->create(['subject' => 'тема', 'creator_id' => $sender->id]);
    $dmail = Dmail::query()->create([
        'thread_id' => $thread->id,
        'from_id' => $sender->id,
        'to_id' => $recipient->id,
        'body' => 'старое',
        'has_seen' => false,
    ]);

    $this->actingAs($sender)
        ->patch("/dmails/{$dmail->ulid}", ['body' => 'исправленное'])
        ->assertRedirect();

    $dmail->refresh();

    expect($dmail->body)->toBe('исправленное');
    expect($dmail->edited_at)->not->toBeNull();
});

test('recipient cannot edit a dmail sent to them', function () {
    $sender = editTestUser();
    $recipient = editTestUser();

    $thread = DmailThread::query()->create(['subject' => 'тема', 'creator_id' => $sender->id]);
    $dmail = Dmail::query()->create([
        'thread_id' => $thread->id,
        'from_id' => $sender->id,
        'to_id' => $recipient->id,
        'body' => 'старое',
        'has_seen' => false,
    ]);

    $this->actingAs($recipient)
        ->patch("/dmails/{$dmail->ulid}", ['body' => 'подмена'])
        ->assertForbidden();

    expect($dmail->fresh()->body)->toBe('старое');
});
