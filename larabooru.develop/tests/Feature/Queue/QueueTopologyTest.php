<?php

use App\Jobs\AggregateDailyAnalyticsJob;
use App\Jobs\ApplyTagAliasJob;
use App\Jobs\MassEditTagsJob;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Jobs\RecordAnalyticsEventJob;
use App\Jobs\RegeneratePreviewsJob;
use App\Jobs\RewriteTagArraysJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * G4 + G5 ревью 2026-12-12: короткие очереди повторяются быстро, длинные живут
 * на соединении `long`, у тяжёлых джоб есть таймаут и уникальность.
 */
test('short queues retry fast while long jobs use a dedicated connection', function () {
    expect(config('queue.connections.redis.retry_after'))->toBe(150)
        ->and(config('queue.connections.database.retry_after'))->toBe(90)
        ->and(config('queue.connections.long.retry_after'))->toBe(1860)
        ->and(config('queue.connections.long.after_commit'))->toBeTrue()
        ->and(config('queue.connections.images.retry_after'))->toBe(660)
        ->and(config('queue.connections.analytics.retry_after'))->toBe(360)
        // В тестах и e2e приложение работает на `sync` — явные соединения тоже
        // sync, иначе джобы ушли бы в Redis без воркера.
        ->and(config('queue.connections.long.driver'))->toBe('sync')
        ->and(config('queue.connections.images.driver'))->toBe('sync')
        ->and(config('queue.connections.analytics.driver'))->toBe('sync');
});

test('horizon consumes long queues from the long connection', function () {
    expect(config('horizon.defaults.supervisor-video.connection'))->toBe('long')
        ->and(config('horizon.defaults.supervisor-video.timeout'))->toBe(1800)
        ->and(config('horizon.defaults.supervisor-tags.connection'))->toBe('long')
        ->and(config('horizon.defaults.supervisor-tags.queue'))->toBe(['tags'])
        ->and(config('horizon.defaults.supervisor-tags.timeout'))->toBe(900)
        ->and(config('horizon.environments.production.supervisor-tags'))->not->toBeNull()
        ->and(config('horizon.environments.local.supervisor-tags'))->not->toBeNull();
});

test('the video job is routed to the long connection', function () {
    $job = new ProcessUploadedVideoJob(1, '/tmp/video.mp4');

    expect($job->connection)->toBe('long')
        ->and($job->queue)->toBe('video');
});

test('image and analytics jobs use their own connections', function () {
    $image = new ProcessUploadedPostJob(1, '/tmp/image.png');
    $previews = new RegeneratePreviewsJob(1);
    $event = new RecordAnalyticsEventJob('posts.viewed');
    $aggregate = new AggregateDailyAnalyticsJob;

    expect($image->connection)->toBe('images')
        ->and($previews->connection)->toBe('images')
        ->and($event->connection)->toBe('analytics')
        ->and($aggregate->connection)->toBe('analytics');
});

test('long tag jobs are unique, time-limited and on the tags queue', function () {
    $alias = new ApplyTagAliasJob(5);
    $rewrite = new RewriteTagArraysJob(7);
    $mass = new MassEditTagsJob(1, 2, [3, 4], ['a'], ['b']);

    expect($alias)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($alias->connection)->toBe('long')
        ->and($alias->queue)->toBe('tags')
        ->and($alias->uniqueId())->toBe('5')
        ->and($rewrite)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($rewrite->connection)->toBe('long')
        ->and($rewrite->queue)->toBe('tags')
        ->and($rewrite->uniqueId())->toBe('7')
        ->and($mass)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($mass->connection)->toBe('long')
        ->and($mass->queue)->toBe('tags')
        ->and($mass->uniqueId())->toBe(sha1('3,4|a|b'));
});

test('long jobs declare timeout and tries attributes', function () {
    $timeouts = [
        ApplyTagAliasJob::class => [900, 2],
        RewriteTagArraysJob::class => [600, 2],
        MassEditTagsJob::class => [1800, 1],
    ];

    foreach ($timeouts as $class => [$timeout, $tries]) {
        $attributes = (new ReflectionClass($class))->getAttributes(Timeout::class);

        expect($attributes)->toHaveCount(1)
            ->and($attributes[0]->newInstance()->timeout)->toBe($timeout);

        $triesAttributes = (new ReflectionClass($class))->getAttributes(Tries::class);

        expect($triesAttributes)->toHaveCount(1)
            ->and($triesAttributes[0]->newInstance()->tries)->toBe($tries);
    }
});
