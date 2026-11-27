<?php

use App\Models\Dmail;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Ответы на сообщения форума (2026-11-27): один уровень, уведомление автору.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function forumReplyUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

function forumReplyTopicWithPost(User $author): array
{
    $topic = ForumTopic::factory()->create(['creator_id' => $author->id]);
    $post = ForumPost::query()->create([
        'topic_id' => $topic->getKey(),
        'creator_id' => $author->id,
        'body' => 'первое сообщение',
    ]);

    return [$topic, $post];
}

test('reply is attached to the parent and notifies its author', function () {
    $author = forumReplyUser();
    $replier = forumReplyUser();
    [$topic, $parent] = forumReplyTopicWithPost($author);

    $this->actingAs($replier)
        ->post("/forum/{$topic->ulid}/replies", [
            'body' => 'ответ на сообщение',
            'parent_ulid' => $parent->ulid,
        ])
        ->assertRedirect();

    $reply = ForumPost::query()->where('body', 'ответ на сообщение')->firstOrFail();

    expect((int) $reply->parent_id)->toBe((int) $parent->getKey());

    $notification = $author->notifications()->latest()->first();
    expect($notification)->not->toBeNull();
    expect($notification->data['type'])->toBe('forum_reply');
    expect($notification->data['topic_ulid'])->toBe($topic->ulid);
    expect($notification->data['parent_post_ulid'])->toBe($parent->ulid);

    expect(Dmail::query()->where('to_id', $author->id)->where('from_id', $replier->id)->exists())
        ->toBeTrue();
});

test('reply to a reply is attached to the root message', function () {
    $author = forumReplyUser();
    $replier = forumReplyUser();
    [$topic, $root] = forumReplyTopicWithPost($author);

    $first = ForumPost::query()->create([
        'topic_id' => $topic->getKey(),
        'parent_id' => $root->getKey(),
        'creator_id' => $author->id,
        'body' => 'ответ первого уровня',
    ]);

    $this->actingAs($replier)
        ->post("/forum/{$topic->ulid}/replies", [
            'body' => 'ответ на ответ',
            'parent_ulid' => $first->ulid,
        ])
        ->assertRedirect();

    $second = ForumPost::query()->where('body', 'ответ на ответ')->firstOrFail();

    expect((int) $second->parent_id)->toBe((int) $root->getKey());
});

test('parent from another topic is ignored', function () {
    $author = forumReplyUser();
    [$topic] = forumReplyTopicWithPost($author);
    [$otherTopic, $foreignParent] = forumReplyTopicWithPost($author);

    $this->actingAs(forumReplyUser())
        ->post("/forum/{$topic->ulid}/replies", [
            'body' => 'ответ с чужим родителем',
            'parent_ulid' => $foreignParent->ulid,
        ])
        ->assertRedirect();

    $reply = ForumPost::query()->where('body', 'ответ с чужим родителем')->firstOrFail();

    expect($reply->parent_id)->toBeNull();
    expect($otherTopic->ulid)->not->toBe($topic->ulid);
});

test('self reply does not notify and does not create a dmail', function () {
    $author = forumReplyUser();
    [$topic, $parent] = forumReplyTopicWithPost($author);

    $this->actingAs($author)
        ->post("/forum/{$topic->ulid}/replies", [
            'body' => 'сам себе',
            'parent_ulid' => $parent->ulid,
        ])
        ->assertRedirect();

    expect($author->notifications()->count())->toBe(0);
    expect(Dmail::query()->count())->toBe(0);
});
