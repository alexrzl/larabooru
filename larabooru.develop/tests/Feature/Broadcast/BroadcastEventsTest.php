<?php

use App\Events\AnalyticsUpdated;
use App\Events\CommentFlagged;
use App\Events\CommentPosted;
use App\Events\DmailReceived;
use App\Events\ForumReplyPosted;
use App\Events\JobFailed;
use App\Events\JobProgressUpdated;
use App\Events\NoteUpdated;
use App\Events\PostFlagged;
use App\Events\PostScoreChanged;
use App\Events\PostStatusChanged;
use App\Events\TagSubscriptionMatch;
use App\Events\UserBanned;
use App\Jobs\BroadcastPostScoreChangedJob;
use App\Models\Ban;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\FlaggedPostDetail;
use App\Models\ForumPost;
use App\Models\JobTask;
use App\Models\Note;
use App\Models\Post;
use App\Models\PostVote;
use App\Models\Tag;
use App\Models\User;
use App\Services\Media\JobFailureReporter;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * Фаза 5.1/5.3 — broadcast-события: каналы и payload'ы строго по разделу 6 ТЗ
 * (ADR-0021), правило приватности, троттлинг `PostScoreChanged`.
 */

/** Имена каналов события, включая протокольные префиксы `private-`/`presence-`. */
function broadcastChannels(ShouldBroadcast $event): array
{
    return array_map(static fn (object $channel): string => (string) $channel->name, $event->broadcastOn());
}

/** Отсортированные ключи payload'а — чтобы сравнивать набор, а не порядок. */
function broadcastPayloadKeys(object $event): array
{
    /** @var array<string, mixed> $payload */
    $payload = $event->broadcastWith();

    $keys = array_keys($payload);
    sort($keys);

    return $keys;
}

test('every event uses the channel and payload keys of the contract', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);
    $note = Note::factory()->create(['post_id' => $post->id]);
    $forumPost = ForumPost::factory()->create();
    $flag = FlaggedPostDetail::factory()->create(['post_id' => $post->id]);
    $dmail = Dmail::factory()->create();
    $ban = Ban::factory()->create(['user_id' => $user->id]);
    $task = JobTask::factory()->create(['user_id' => $user->id]);
    $tag = Tag::factory()->create();

    $cases = [
        'CommentPosted' => [
            'event' => new CommentPosted($comment),
            'channels' => ['post.'.$post->ulid],
            // `parent_ulid` (ADR-0021 п. 11): ULID родителя для ответов или `null`.
            'keys' => ['author', 'body', 'comment_ulid', 'created_at', 'parent_ulid', 'post_ulid'],
        ],
        'NoteUpdated' => [
            'event' => new NoteUpdated($note),
            'channels' => ['post.'.$post->ulid],
            'keys' => ['is_active', 'note_ulid', 'post_ulid', 'version'],
        ],
        'PostStatusChanged' => [
            'event' => new PostStatusChanged($post),
            'channels' => ['post.'.$post->ulid],
            'keys' => ['post_ulid', 'status'],
        ],
        'PostScoreChanged' => [
            'event' => new PostScoreChanged($post),
            'channels' => ['post.'.$post->ulid],
            'keys' => ['new_score', 'post_ulid'],
        ],
        'ForumReplyPosted' => [
            'event' => new ForumReplyPosted($forumPost),
            'channels' => ['forum.topic.'.$forumPost->topic->ulid],
            'keys' => ['author', 'body', 'created_at', 'forum_post_ulid', 'parent_ulid', 'topic_ulid'],
        ],
        'PostFlagged' => [
            'event' => new PostFlagged($flag),
            'channels' => ['private-moderation.queue'],
            'keys' => ['flagged_at', 'post_ulid', 'reason'],
        ],
        'CommentFlagged' => [
            'event' => new CommentFlagged($comment, 'спам'),
            'channels' => ['private-moderation.queue'],
            'keys' => ['comment_ulid', 'flagged_at', 'post_ulid', 'reason'],
        ],
        'DmailReceived' => [
            'event' => new DmailReceived($dmail),
            'channels' => ['private-user.'.$dmail->to_id],
            'keys' => ['dmail_ulid', 'from', 'subject', 'thread_ulid'],
        ],
        'TagSubscriptionMatch' => [
            'event' => new TagSubscriptionMatch($user->id, $tag, $post),
            'channels' => ['private-user.'.$user->id],
            'keys' => ['post_ulid', 'tag'],
        ],
        'UserBanned' => [
            'event' => new UserBanned($ban),
            'channels' => ['private-user.'.$ban->user_id],
            'keys' => ['banned_by', 'expires_at', 'reason', 'user_id'],
        ],
        'JobProgressUpdated' => [
            'event' => new JobProgressUpdated($task),
            'channels' => ['private-user.'.$task->user_id.'.jobs'],
            'keys' => ['job_task_ulid', 'progress', 'status', 'type'],
        ],
        'AnalyticsUpdated' => [
            'event' => new AnalyticsUpdated('2026-11-18', [
                ['metric' => 'posts.uploaded', 'dimension' => '', 'value' => 3],
            ]),
            'channels' => ['private-admin.dashboard'],
            'keys' => ['date', 'metrics'],
        ],
        'JobFailed' => [
            'event' => new JobFailed($task, 'images', 'App\Jobs\ProcessUploadedPostJob', 'boom'),
            'channels' => ['private-admin.dashboard'],
            'keys' => ['error_message', 'job_class', 'job_task_ulid', 'queue'],
        ],
    ];

    expect($cases)->toHaveCount(13);

    foreach ($cases as $name => $case) {
        $event = $case['event'];

        expect($event)->toBeInstanceOf(ShouldBroadcast::class, "{$name} должен реализовывать ShouldBroadcast")
            // Короткое имя: без `broadcastAs()` Laravel отправляет FQCN
            // (`App\Events\PostStatusChanged`) и клиент его не поймает — поймано
            // живой проверкой 2026-11-18.
            ->and($event->broadcastAs())->toBe($name, "короткое имя {$name}")
            ->and(broadcastChannels($event))->toBe($case['channels'], "каналы {$name}")
            ->and(broadcastPayloadKeys($event))->toBe($case['keys'], "payload {$name}");
    }
});

test('public post channels never carry service fields', function () {
    $post = Post::factory()->create(['source' => 'https://example.com/art', 'md5' => str_repeat('a', 32)]);
    $comment = Comment::factory()->create(['post_id' => $post->id, 'ip_addr' => '10.0.0.1']);

    $payload = (new CommentPosted($comment))->broadcastWith();

    expect(array_keys($payload))->not->toContain('md5')
        ->and(array_keys($payload))->not->toContain('ip_addr')
        ->and(array_keys($payload))->not->toContain('email')
        ->and($payload)->not->toContain('10.0.0.1');
});

test('public channels carry the author handle instead of the internal user id', function () {
    $user = User::factory()->create(['handle' => 'author_handle', 'name' => 'Author Name']);
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $user->id]);
    $forumPost = ForumPost::factory()->create(['creator_id' => $user->id]);

    $commentAuthor = (new CommentPosted($comment))->broadcastWith()['author'];
    $replyAuthor = (new ForumReplyPosted($forumPost))->broadcastWith()['author'];

    // Н15 пост-ревью 2026-11-23: каналы `post.{ulid}` и `forum.topic.{ulid}` публичные,
    // внутренний `user.id` в них не отдаётся (ADR-0021 п. 8) — только публичный `handle`.
    expect($commentAuthor)->toBe(['handle' => 'author_handle', 'name' => 'Author Name'])
        ->and($replyAuthor)->toBe(['handle' => 'author_handle', 'name' => 'Author Name']);
});

test('events of the public post channel are not broadcast for private posts', function () {
    $private = Post::factory()->private()->create();
    $unlisted = Post::factory()->unlisted()->create();

    $privateComment = Comment::factory()->create(['post_id' => $private->id]);
    $unlistedComment = Comment::factory()->create(['post_id' => $unlisted->id]);

    expect(broadcastChannels(new CommentPosted($privateComment)))->toBe([])
        ->and(broadcastChannels(new NoteUpdated(Note::factory()->create(['post_id' => $private->id]))))->toBe([])
        ->and(broadcastChannels(new PostStatusChanged($private)))->toBe([])
        ->and(broadcastChannels(new PostScoreChanged($private)))->toBe([])
        // `unlisted` виден гостю по ссылке — событие уходит (ADR-0021).
        ->and(broadcastChannels(new CommentPosted($unlistedComment)))->toBe(['post.'.$unlisted->ulid]);
});

test('post observer broadcasts a status change', function () {
    Event::fake([PostStatusChanged::class]);

    $post = Post::factory()->create(['status' => Post::STATUS_PENDING]);

    $post->update(['status' => Post::STATUS_ACTIVE]);

    Event::assertDispatched(
        PostStatusChanged::class,
        fn (PostStatusChanged $event): bool => $event->post->is($post)
            && $event->broadcastWith()['status'] === Post::STATUS_ACTIVE,
    );
});

test('job failure reporter broadcasts for the admin dashboard', function () {
    Event::fake([JobFailed::class]);

    $task = JobTask::factory()->create();

    app(JobFailureReporter::class)->report($task->id, 'App\Jobs\ProcessUploadedPostJob', new RuntimeException('boom'), 'images');

    Event::assertDispatched(
        JobFailed::class,
        fn (JobFailed $event): bool => $event->task->is($task)
            && $event->queue === 'images'
            && $event->errorMessage === 'boom',
    );

    expect($task->refresh()->status)->toBe(JobTask::STATUS_FAILED);
});

test('post score broadcast is throttled to one job per five seconds', function () {
    Queue::fake();

    $post = Post::factory()->create();

    // Серия голосов в пределах 5 секунд даёт один джоб (уникальность), а значит
    // один broadcast — троттлинг из 5.3/ADR-0021.
    PostVote::factory()->create(['post_id' => $post->id]);
    PostVote::factory()->create(['post_id' => $post->id]);

    Queue::assertPushedTimes(BroadcastPostScoreChangedJob::class, 1);

    $job = new BroadcastPostScoreChangedJob($post->id);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueFor)->toBe(5)
        ->and($job->uniqueId())->toBe('post-score:'.$post->id);
});

test('unique lock of the score job blocks a repeated broadcast', function () {
    $job = new BroadcastPostScoreChangedJob(Post::factory()->create()->id);
    $lock = app(UniqueLock::class);

    expect($lock->acquire($job))->toBeTrue()
        ->and($lock->acquire($job))->toBeFalse();

    $lock->release($job);

    expect($lock->acquire($job))->toBeTrue();
});

test('score job broadcasts the current score', function () {
    $post = Post::factory()->create(['score' => 7]);

    Event::fake([PostScoreChanged::class]);

    (new BroadcastPostScoreChangedJob($post->id))->handle();

    Event::assertDispatched(
        PostScoreChanged::class,
        fn (PostScoreChanged $event): bool => $event->post->is($post)
            && $event->broadcastWith()['new_score'] === 7,
    );
});
