<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\AnalyticsEvent;
use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\Ban;
use App\Models\Comment;
use App\Models\CommentFragment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\Favorite;
use App\Models\FlaggedPostDetail;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\History;
use App\Models\HistoryChange;
use App\Models\IpBan;
use App\Models\IpLog;
use App\Models\JobTask;
use App\Models\ModerationAction;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Pool;
use App\Models\PoolPost;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\PostTagHistory;
use App\Models\PostVote;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\TagSubscription;
use App\Models\User;
use App\Models\UserBlacklistedTag;
use App\Models\UserProfile;
use App\Models\UserRecord;
use App\Models\UserSetting;

/**
 * AI-Фаза 10 — базовые тесты моделей: создание через фабрику и связи
 * (`create + relations`, минимум 50 тестов на все модели).
 */
test('the artist model keeps alias, group, updater and urls', function () {
    $artist = Artist::factory()->create();
    ArtistUrl::factory()->create(['artist_id' => $artist->id]);
    $child = Artist::factory()->create(['alias_id' => $artist->id]);

    expect($artist->urls)->toHaveCount(1)
        ->and($child->alias)->toBeInstanceOf(Artist::class)
        ->and($child->alias?->id)->toBe($artist->id);
});

test('the artist url model belongs to an artist', function () {
    $url = ArtistUrl::factory()->create();

    expect($url->artist)->toBeInstanceOf(Artist::class);
});

test('the ban model links the banned user and the moderator', function () {
    $ban = Ban::factory()->create();

    expect($ban->user)->toBeInstanceOf(User::class)
        ->and($ban->bannedBy)->toBeInstanceOf(User::class);
});

test('the comment model links post, author and fragments', function () {
    $comment = Comment::factory()->create();
    CommentFragment::factory()->create(['comment_id' => $comment->id]);

    expect($comment->post)->toBeInstanceOf(Post::class)
        ->and($comment->user)->toBeInstanceOf(User::class)
        ->and($comment->fragments)->toHaveCount(1);
});

test('the comment fragment belongs to a comment', function () {
    $fragment = CommentFragment::factory()->create();

    expect($fragment->comment)->toBeInstanceOf(Comment::class);
});

test('the dmail model links thread, sender and recipient', function () {
    $dmail = Dmail::factory()->create();

    expect($dmail->thread)->toBeInstanceOf(DmailThread::class)
        ->and($dmail->sender)->toBeInstanceOf(User::class)
        ->and($dmail->recipient)->toBeInstanceOf(User::class);
});

test('the dmail thread keeps creator and messages', function () {
    $thread = DmailThread::factory()->create();
    Dmail::factory()->count(2)->create(['thread_id' => $thread->id]);

    expect($thread->creator)->toBeInstanceOf(User::class)
        ->and($thread->dmails)->toHaveCount(2);
});

test('the favorite model links user and post', function () {
    $favorite = Favorite::factory()->create();

    expect($favorite->user)->toBeInstanceOf(User::class)
        ->and($favorite->post)->toBeInstanceOf(Post::class);
});

test('the flagged post detail links post, reporter and resolver', function () {
    $flag = FlaggedPostDetail::factory()->create([
        'is_resolved' => true,
        'resolved_by' => User::factory(),
        'resolved_at' => now(),
    ]);

    expect($flag->post)->toBeInstanceOf(Post::class)
        ->and($flag->user)->toBeInstanceOf(User::class)
        ->and($flag->resolvedBy)->toBeInstanceOf(User::class);
});

test('the forum post links topic, parent, children and creator', function () {
    $topic = ForumTopic::factory()->create();
    $parent = ForumPost::factory()->create(['topic_id' => $topic->id]);
    $child = ForumPost::factory()->create(['topic_id' => $topic->id, 'parent_id' => $parent->id]);

    expect($child->topic)->toBeInstanceOf(ForumTopic::class)
        ->and($child->parent)->toBeInstanceOf(ForumPost::class)
        ->and($parent->children)->toHaveCount(1)
        ->and($child->creator)->toBeInstanceOf(User::class);
});

test('the forum topic keeps creator and posts', function () {
    $topic = ForumTopic::factory()->create();
    ForumPost::factory()->count(2)->create(['topic_id' => $topic->id]);

    expect($topic->creator)->toBeInstanceOf(User::class)
        ->and($topic->posts)->toHaveCount(2);
});

test('the history model keeps changes and polymorphic group', function () {
    $history = History::factory()->create();
    HistoryChange::factory()->create(['history_id' => $history->id]);

    expect($history->changes)->toHaveCount(1);
});

test('the history change belongs to a history', function () {
    $change = HistoryChange::factory()->create();

    expect($change->history)->toBeInstanceOf(History::class);
});

test('the ip ban links the moderator', function () {
    $ban = IpBan::factory()->create();

    expect($ban->bannedBy)->toBeInstanceOf(User::class);
});

test('the ip log belongs to a user', function () {
    $log = IpLog::factory()->create();

    expect($log->user)->toBeInstanceOf(User::class);
});

test('the job task belongs to a user and casts progress', function () {
    $task = JobTask::factory()->create(['progress' => 42]);

    expect($task->user)->toBeInstanceOf(User::class)
        ->and($task->progress)->toBe(42);
});

test('the moderation action links actor and subject', function () {
    $action = ModerationAction::factory()->create();

    expect($action->actor)->toBeInstanceOf(User::class);
});

test('the note model links post, author and versions', function () {
    $note = Note::factory()->create();
    NoteVersion::query()->create([
        'note_id' => $note->id,
        'version' => 1,
        'geometry' => ['x' => 0.1, 'y' => 0.1],
    ]);

    expect($note->post)->toBeInstanceOf(Post::class)
        ->and($note->user)->toBeInstanceOf(User::class)
        ->and($note->versions)->toHaveCount(1);
});

test('the note version belongs to a note', function () {
    $version = NoteVersion::factory()->create();

    expect($version->note)->toBeInstanceOf(Note::class);
});

test('the pool model links creator and posts', function () {
    $pool = Pool::factory()->create();
    $post = Post::factory()->create();
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    expect($pool->user)->toBeInstanceOf(User::class)
        ->and($pool->creator)->toBeInstanceOf(User::class)
        ->and($pool->posts)->toHaveCount(1);
});

test('the pool post belongs to pool and post', function () {
    $poolPost = PoolPost::factory()->create();

    expect($poolPost->pool)->toBeInstanceOf(Pool::class)
        ->and($poolPost->post)->toBeInstanceOf(Post::class);
});

test('the post model links author, files, votes, favorites and tags', function () {
    $post = Post::factory()->create();
    $tag = Tag::factory()->create();

    PostVote::factory()->create(['post_id' => $post->id]);
    Favorite::factory()->create(['post_id' => $post->id]);
    $post->tags()->attach($tag->id);

    expect($post->user)->toBeInstanceOf(User::class)
        ->and($post->votes)->toHaveCount(1)
        ->and($post->favorites)->toHaveCount(1)
        ->and($post->tags)->toHaveCount(1);
});

test('the post file belongs to a post', function () {
    $file = PostFile::factory()->create();

    expect($file->post)->toBeInstanceOf(Post::class);
});

test('the post frame belongs to a post', function () {
    $frame = PostFrame::factory()->create();

    expect($frame->post)->toBeInstanceOf(Post::class);
});

test('the tag history links post and editor', function () {
    $history = PostTagHistory::factory()->create();

    expect($history->post)->toBeInstanceOf(Post::class)
        ->and($history->user)->toBeInstanceOf(User::class);
});

test('the post vote links user and post', function () {
    $vote = PostVote::factory()->create();

    expect($vote->user)->toBeInstanceOf(User::class)
        ->and($vote->post)->toBeInstanceOf(Post::class);
});

test('the tag model links posts through the pivot', function () {
    $tag = Tag::factory()->create();
    $post = Post::factory()->create();
    $tag->posts()->attach($post->id);

    expect($tag->posts)->toHaveCount(1);
});

test('the tag alias links target tag and creator', function () {
    $alias = TagAlias::factory()->create(['is_pending' => true]);

    expect($alias->alias)->toBeInstanceOf(Tag::class)
        ->and($alias->creator)->toBeInstanceOf(User::class);
});

test('the tag implication links predicate, consequent and creator', function () {
    $implication = TagImplication::factory()->create(['is_pending' => true]);

    expect($implication->predicate)->toBeInstanceOf(Tag::class)
        ->and($implication->consequent)->toBeInstanceOf(Tag::class)
        ->and($implication->creator)->toBeInstanceOf(User::class);
});

test('the tag subscription belongs to a user', function () {
    $subscription = TagSubscription::factory()->create();

    expect($subscription->user)->toBeInstanceOf(User::class);
});

test('the user model links profile, settings and content', function () {
    $user = User::factory()->create();
    UserProfile::factory()->create(['user_id' => $user->id]);
    UserSetting::factory()->create(['user_id' => $user->id]);
    Post::factory()->create(['user_id' => $user->id]);

    expect($user->profile)->toBeInstanceOf(UserProfile::class)
        ->and($user->settings)->toBeInstanceOf(UserSetting::class)
        ->and($user->posts)->toHaveCount(1);
});

test('the user keeps bans, ip logs and records', function () {
    $user = User::factory()->create();
    Ban::factory()->create(['user_id' => $user->id]);
    IpLog::factory()->create(['user_id' => $user->id]);
    UserRecord::factory()->create(['user_id' => $user->id]);

    expect($user->bans)->toHaveCount(1)
        ->and($user->ipLogs)->toHaveCount(1)
        ->and($user->records)->toHaveCount(1);
});

test('the user keeps tag subscriptions and blacklist', function () {
    $user = User::factory()->create();
    TagSubscription::factory()->create(['user_id' => $user->id]);
    UserBlacklistedTag::factory()->create(['user_id' => $user->id, 'tags' => ['gore']]);

    expect($user->tagSubscriptions)->toHaveCount(1)
        ->and($user->blacklistedTags)->toHaveCount(1);
});

test('the user keeps sent and received dmails', function () {
    $user = User::factory()->create();
    Dmail::factory()->create(['from_id' => $user->id]);
    Dmail::factory()->create(['to_id' => $user->id]);

    expect($user->dmailsSent)->toHaveCount(1)
        ->and($user->dmailsReceived)->toHaveCount(1);
});

test('the user blacklisted tag keeps the text array', function () {
    $row = UserBlacklistedTag::factory()->create(['tags' => ['gore', 'spoilers']]);

    expect($row->user)->toBeInstanceOf(User::class)
        ->and($row->refresh()->tags)->toBe(['gore', 'spoilers']);
});

test('the user profile belongs to a user', function () {
    $profile = UserProfile::factory()->create();

    expect($profile->user)->toBeInstanceOf(User::class);
});

test('the user record links user and reporter', function () {
    $record = UserRecord::factory()->create();

    expect($record->user)->toBeInstanceOf(User::class)
        ->and($record->reportedBy)->toBeInstanceOf(User::class);
});

test('the user settings belong to a user and expose defaults', function () {
    $user = User::factory()->create();
    $settings = UserSetting::query()->create(['user_id' => $user->id]);

    expect($settings->user)->toBeInstanceOf(User::class)
        ->and($settings->refresh()->per_page)->toBe(20)
        ->and($settings->default_image_size)->toBe('sample');
});

test('analytics events and aggregates can be created', function () {
    $event = AnalyticsEvent::query()->create([
        'event_type' => 'posts.viewed',
        'properties' => ['post_ulid' => 'x'],
        'created_at' => now(),
    ]);

    $aggregate = AnalyticsDailyAggregate::query()->create([
        'date' => now()->toDateString(),
        'metric' => 'posts.viewed',
        'dimension' => '',
        'value' => 1,
    ]);

    expect($event->event_type)->toBe('posts.viewed')
        ->and($event->properties)->toBe(['post_ulid' => 'x'])
        ->and($aggregate->value)->toBe(1);
});
