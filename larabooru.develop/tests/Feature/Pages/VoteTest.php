<?php

use App\Models\Post;
use App\Models\PostVote;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 6.1 — голосование (`VotePostAction`, `PostVoteObserver`, отзыв голоса).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function voter(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

test('user can vote for an active post and score is recomputed', function () {
    $user = voter();
    $post = Post::factory()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertRedirect();

    expect(PostVote::query()->where('post_id', $post->id)->where('user_id', $user->id)->value('score'))
        ->toBe(1)
        ->and($post->refresh()->score)->toBe(1);
});

test('user cannot vote twice', function () {
    $user = voter();
    $post = Post::factory()->create();
    PostVote::query()->create(['user_id' => $user->id, 'post_id' => $post->id, 'score' => 1]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertSessionHasErrors('score');

    expect(PostVote::query()->where('post_id', $post->id)->count())->toBe(1);
});

test('user can switch a vote from like to dislike', function () {
    $user = voter();
    $post = Post::factory()->create();
    PostVote::query()->create(['user_id' => $user->id, 'post_id' => $post->id, 'score' => 1]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/vote", ['score' => -1])
        ->assertRedirect();

    // B5: удаление и создание идут одной транзакцией, голос остаётся один.
    expect(PostVote::query()->where('post_id', $post->id)->where('user_id', $user->id)->value('score'))->toBe(-1)
        ->and(PostVote::query()->where('post_id', $post->id)->where('user_id', $user->id)->count())->toBe(1)
        ->and($post->refresh()->score)->toBe(-1);
});

test('user cannot vote for own post', function () {
    $user = voter();
    $post = Post::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertSessionHasErrors('score');

    expect(PostVote::query()->count())->toBe(0);
});

test('cannot vote for a post that is not active', function () {
    $user = voter();
    $post = Post::factory()->pending()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/vote", ['score' => 1])
        ->assertSessionHasErrors('score');

    expect(PostVote::query()->count())->toBe(0);
});

test('user can withdraw a vote and the score goes back to zero', function () {
    $user = voter();
    $post = Post::factory()->create();
    PostVote::query()->create(['user_id' => $user->id, 'post_id' => $post->id, 'score' => -1]);

    $this->actingAs($user)
        ->delete("/posts/{$post->ulid}/vote")
        ->assertRedirect();

    expect(PostVote::query()->count())->toBe(0)
        ->and($post->refresh()->score)->toBe(0);
});

test('guest is redirected from voting', function () {
    $post = Post::factory()->create();

    $this->post("/posts/{$post->ulid}/vote", ['score' => 1])->assertRedirect('/login');
});

test('post page exposes the current vote', function () {
    $user = voter();
    $post = Post::factory()->create();
    PostVote::query()->create(['user_id' => $user->id, 'post_id' => $post->id, 'score' => -1]);

    $this->actingAs($user)
        ->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Show')
            ->where('post.my_vote', -1));
});
