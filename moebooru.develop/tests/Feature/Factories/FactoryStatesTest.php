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
 * AI-Фаза 4.1 — фабрики и их состояния (docs/ai-phase-04.md).
 */
test('post factory withFiles creates original, preview and sample rows', function () {
    $post = Post::factory()->withFiles()->create();

    $files = $post->files()->orderBy('id')->get();

    expect($files)->toHaveCount(3)
        ->and($files->pluck('type')->all())->toBe([
            PostFile::TYPE_ORIGINAL,
            PostFile::TYPE_PREVIEW,
            PostFile::TYPE_SAMPLE,
        ])
        ->and($files[0]->path)->toBe(sprintf(
            'originals/%s/%s/%s.%s',
            $post->created_at->format('Y'),
            $post->created_at->format('m'),
            $post->md5,
            $post->file_ext,
        ))
        ->and($files[1]->path)->toBe("previews/{$post->md5}/{$post->md5}-preview.webp")
        ->and($files[2]->path)->toBe("previews/{$post->md5}/{$post->md5}-sample.webp");
});

test('post factory withVideo creates mp4 original, jpg preview and webm sample', function () {
    $post = Post::factory()->withVideo()->create();

    expect($post->file_ext)->toBe('mp4')
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->value('path'))->toEndWith("{$post->md5}.mp4")
        ->and($post->files()->where('type', PostFile::TYPE_PREVIEW)->value('path'))->toBe("previews/{$post->md5}/{$post->md5}-preview.jpg")
        ->and($post->files()->where('type', PostFile::TYPE_SAMPLE)->value('path'))->toBe("samples/{$post->md5}/{$post->md5}-sample.webm");
});

test('post factory states cover status, visibility and tags', function () {
    $post = Post::factory()->flagged()->unlisted()->withTags(['1girl', 'cat_ears'])->create();

    expect($post->status)->toBe(Post::STATUS_FLAGGED)
        ->and($post->visibility)->toBe(Post::VISIBILITY_UNLISTED)
        ->and($post->tags_array)->toBe(['1girl', 'cat_ears'])
        ->and($post->tags_string)->toBe('1girl cat_ears')
        ->and($post->md5)->toHaveLength(32)
        ->and($post->ulid)->toHaveLength(26);
});

test('tag factory creates tags of every category', function () {
    foreach ([
        Tag::CATEGORY_GENERAL,
        Tag::CATEGORY_ARTIST,
        Tag::CATEGORY_COPYRIGHT,
        Tag::CATEGORY_CHARACTER,
        Tag::CATEGORY_META,
    ] as $category) {
        Tag::factory()->category($category)->create();
    }

    foreach ([
        Tag::CATEGORY_GENERAL,
        Tag::CATEGORY_ARTIST,
        Tag::CATEGORY_COPYRIGHT,
        Tag::CATEGORY_CHARACTER,
        Tag::CATEGORY_META,
    ] as $category) {
        expect(Tag::query()->where('category', $category)->count())->toBe(1);
    }
});

test('every model factory creates a record', function () {
    $models = [
        User::class, UserProfile::class, UserSetting::class, UserBlacklistedTag::class,
        TagSubscription::class, IpLog::class, Ban::class, IpBan::class, UserRecord::class,
        Post::class, PostFile::class, PostVote::class, Favorite::class, PostFrame::class,
        PostTagHistory::class, FlaggedPostDetail::class,
        Tag::class, TagAlias::class, TagImplication::class,
        Artist::class, ArtistUrl::class,
        Comment::class, CommentFragment::class,
        ForumTopic::class, ForumPost::class,
        Pool::class, PoolPost::class,
        Note::class, NoteVersion::class,
        Dmail::class, DmailThread::class,
        ModerationAction::class, JobTask::class,
        AnalyticsEvent::class, AnalyticsDailyAggregate::class,
        History::class, HistoryChange::class,
    ];

    foreach ($models as $model) {
        $before = $model::query()->count();

        $model::factory()->create();

        expect($model::query()->count())->toBe(
            $before + 1,
            "Фабрика {$model} не создала запись",
        );
    }

    expect($models)->toHaveCount(37);
});
