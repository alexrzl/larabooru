<?php

use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — Forum API: ответ в теме.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function forumUser(): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['posts.write'])->plainTextToken];
}

test('a user can reply to a topic', function () {
    [$user, $token] = forumUser();
    $topic = ForumTopic::factory()->create(['is_locked' => false, 'response_count' => 0]);

    $this->withToken($token)
        ->postJson("/api/v1/forum_topics/{$topic->ulid}/replies", ['body' => 'great topic'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'great topic')
        // Н3 пост-ревью 2026-11-23: автор должен быть в ответе, а не null.
        ->assertJsonPath('data.creator_name', $user->name);

    $reply = ForumPost::query()->where('topic_id', $topic->id)->firstOrFail();

    expect(ForumPost::query()->where('topic_id', $topic->id)->count())->toBe(1)
        ->and($topic->refresh()->response_count)->toBe(1)
        // Н3: в `forum_posts` есть только `creator_id`; `user_id` молча терялся.
        ->and($reply->creator_id)->toBe($user->id);
});

test('a locked topic rejects replies', function () {
    [, $token] = forumUser();
    $topic = ForumTopic::factory()->create(['is_locked' => true]);

    $this->withToken($token)
        ->postJson("/api/v1/forum_topics/{$topic->ulid}/replies", ['body' => 'hi'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('topic');

    expect(ForumPost::query()->count())->toBe(0);
});

test('guest cannot reply', function () {
    $topic = ForumTopic::factory()->create();

    $this->postJson("/api/v1/forum_topics/{$topic->ulid}/replies", ['body' => 'hi'])
        ->assertUnauthorized();
});
