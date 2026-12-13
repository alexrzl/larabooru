<?php

use App\Events\CommentPosted;
use App\Events\PostFlagged;
use App\Events\PostStatusChanged;
use App\Models\Comment;
use App\Models\FlaggedPostDetail;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Event;

/**
 * AI-Фаза 6 — комментарии, жалобы и закрытие жалоб
 * (`StoreCommentAction`, `FlagPostAction`, `ResolveFlagAction`).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function member(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

test('user can post a comment and it is broadcast', function () {
    Event::fake([CommentPosted::class]);

    $user = member();
    $post = Post::factory()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/comments", ['post_id' => $post->id, 'body' => 'Nice art'])
        ->assertRedirect();

    $comment = Comment::query()->where('post_id', $post->id)->firstOrFail();

    expect($comment->user_id)->toBe($user->id)
        ->and($comment->body)->toBe('Nice art');

    Event::assertDispatched(CommentPosted::class);
});

test('guest cannot post a comment', function () {
    $post = Post::factory()->create();

    $this->post("/posts/{$post->ulid}/comments", ['post_id' => $post->id, 'body' => 'hi'])
        ->assertRedirect('/login');

    expect(Comment::query()->count())->toBe(0);
});

test('user can flag a post and moderators get the event', function () {
    Event::fake([PostFlagged::class]);

    $user = member();
    $post = Post::factory()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'wrong tags'])
        ->assertRedirect();

    $flag = FlaggedPostDetail::query()->firstOrFail();

    expect($flag->post_id)->toBe($post->id)
        ->and($flag->user_id)->toBe($user->id)
        ->and($flag->is_resolved)->toBeFalse();

    Event::assertDispatched(PostFlagged::class);
});

test('the same user cannot flag the same post twice', function () {
    $user = member();
    $post = Post::factory()->create();
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'user_id' => $user->id, 'reason' => 'x']);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'again'])
        ->assertSessionHasErrors('reason');

    expect(FlaggedPostDetail::query()->count())->toBe(1);
});

test('resolving a flag logs the moderation action without deleting the post', function () {
    Event::fake([PostStatusChanged::class]);

    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'dup']);

    $this->actingAs($moderator)
        ->patch("/admin/flagged/{$flag->id}/resolve")
        ->assertRedirect();

    $action = ModerationAction::query()->firstOrFail();

    expect($flag->refresh()->is_resolved)->toBeTrue()
        ->and($flag->resolved_by)->toBe($moderator->id)
        ->and($action->action)->toBe('flag_resolve')
        ->and($action->actor_id)->toBe($moderator->id)
        ->and($post->refresh()->status)->toBe(Post::STATUS_ACTIVE);

    Event::assertNotDispatched(PostStatusChanged::class);
});

test('resolving with delete removes the post and broadcasts the status', function () {
    Event::fake([PostStatusChanged::class]);

    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'illegal']);

    $this->actingAs($moderator)
        ->patch("/admin/flagged/{$flag->id}/resolve", ['delete_post' => true])
        ->assertRedirect();

    expect($post->refresh()->status)->toBe(Post::STATUS_DELETED)
        ->and(ModerationAction::query()->value('action'))->toBe('flag_delete');

    // Follow-up: одно событие на смену статуса (наблюдатель), без дубля из Action.
    Event::assertDispatchedTimes(PostStatusChanged::class, 1);
});

test('resolving twice is rejected', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create([
        'post_id' => $post->id,
        'is_resolved' => true,
        'resolved_by' => $moderator->id,
        'resolved_at' => now(),
    ]);

    $this->actingAs($moderator)
        ->patch("/admin/flagged/{$flag->id}/resolve")
        ->assertSessionHasErrors('flag');

    expect(ModerationAction::query()->count())->toBe(0);
});

test('plain user cannot resolve a flag', function () {
    $user = member();
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create(['post_id' => $post->id]);

    $this->actingAs($user)
        ->patch("/admin/flagged/{$flag->id}/resolve")
        ->assertForbidden();
});
