<?php

use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\JobTask;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 8, остаток: artist create/store/destroy, удаление темы и ответа форума,
 * порядок постов в пуле, версии заметки, страница задачи очереди.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('admin can create and delete an artist', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)
        ->get('/artists/create')
        ->assertRedirect('/artists?modal=create');

    $this->actingAs($admin)
        ->post('/artists', ['name' => 'new_artist', 'urls' => ['https://example.com/a']])
        ->assertRedirect();

    $artist = Artist::query()->where('name', 'new_artist')->firstOrFail();

    // Форма редактирования — модалка на странице художника (2026-11-26).
    $this->actingAs($admin)
        ->get("/artists/{$artist->ulid}/edit")
        ->assertRedirect("/artists/{$artist->ulid}?modal=edit");

    expect(ArtistUrl::query()->where('artist_id', $artist->id)->count())->toBe(1);

    $this->actingAs($admin)->delete("/artists/{$artist->ulid}")->assertRedirect();

    expect(Artist::query()->whereKey($artist->id)->exists())->toBeFalse();
});

test('artist creation requires artists.manage', function () {
    $plain = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($plain)->get('/artists/create')->assertForbidden();
    $this->actingAs($plain)->post('/artists', ['name' => 'nope'])->assertForbidden();
});

test('moderator can delete a forum topic with its replies', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $topic = ForumTopic::factory()->create();
    ForumPost::factory()->count(2)->create(['topic_id' => $topic->id]);

    $plain = tap(User::factory()->create())->assignRole('user');
    $this->actingAs($plain)->delete("/forum/{$topic->ulid}")->assertForbidden();

    $this->actingAs($moderator)->delete("/forum/{$topic->ulid}")->assertRedirect('/forum');

    expect(ForumTopic::query()->whereKey($topic->id)->exists())->toBeFalse()
        ->and(ForumPost::query()->where('topic_id', $topic->id)->count())->toBe(0);
});

test('moderator can delete a single forum reply', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $topic = ForumTopic::factory()->create(['response_count' => 2]);
    $post = ForumPost::factory()->create(['topic_id' => $topic->id]);
    ForumPost::factory()->create(['topic_id' => $topic->id]);

    $this->actingAs($moderator)
        ->delete("/forum/{$topic->ulid}/replies/{$post->ulid}")
        ->assertRedirect();

    expect(ForumPost::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and($topic->refresh()->response_count)->toBe(1);
});

test('reply from another topic is not found', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $topic = ForumTopic::factory()->create();
    $other = ForumTopic::factory()->create();
    $post = ForumPost::factory()->create(['topic_id' => $other->id]);

    $this->actingAs($moderator)
        ->delete("/forum/{$topic->ulid}/replies/{$post->ulid}")
        ->assertNotFound();
});

test('pool posts can be reordered', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $pool = Pool::factory()->create(['user_id' => $admin->id]);
    $first = Post::factory()->create();
    $second = Post::factory()->create();

    $pool->posts()->attach($first->id, ['sequence' => 1]);
    $pool->posts()->attach($second->id, ['sequence' => 2]);

    $this->actingAs($admin)
        ->patch("/pools/{$pool->ulid}/posts/order", ['post_ids' => [$second->id, $first->id]])
        ->assertRedirect();

    expect((int) $pool->posts()->whereKey($second->id)->first()?->pivot?->sequence)->toBe(1)
        ->and((int) $pool->posts()->whereKey($first->id)->first()?->pivot?->sequence)->toBe(2);
});

test('note versions endpoint returns history', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $note = Note::factory()->create(['is_active' => true]);
    NoteVersion::query()->create([
        'note_id' => $note->id,
        'version' => 1,
        'user_id' => $admin->id,
        'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
        'body' => 'first version',
    ]);

    $response = $this->actingAs($admin)->getJson("/notes/{$note->ulid}/versions")->assertOk();

    $response->assertJsonPath('data.0.version', 1)
        ->assertJsonPath('data.0.body', 'first version');
});

test('job task page is staff-only', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $plain = tap(User::factory()->create())->assignRole('user');
    $task = JobTask::factory()->create(['status' => JobTask::STATUS_FAILED, 'error_message' => 'boom']);

    $this->actingAs($plain)->get("/admin/jobs/{$task->ulid}")->assertForbidden();

    $this->actingAs($admin)
        ->get("/admin/jobs/{$task->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/jobs/Show')
            ->hasAll(['job', 'can'])
            ->where('job.ulid', $task->ulid)
            ->where('job.error_message', 'boom'));
});
