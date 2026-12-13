<?php

use App\Jobs\ProcessUploadedVideoJob;
use Illuminate\Queue\Attributes\Timeout;

/**
 * С32 пост-ревью 2026-11-23: `retry_after` обязан быть больше самого долгого
 * horizon-таймаута, иначе Redis вернёт выполняющуюся задачу в очередь.
 */
test('redis retry_after outlives every supervisor on the redis connection', function () {
    $retryAfter = (int) config('queue.connections.redis.retry_after');

    foreach ((array) config('horizon.defaults', []) as $supervisor) {
        if (! is_array($supervisor) || ($supervisor['connection'] ?? 'redis') !== 'redis') {
            continue;
        }

        expect($retryAfter)->toBeGreaterThan((int) ($supervisor['timeout'] ?? 0));
    }

    // Длинные задачи читает соединение `long` — у него свой, длинный retry_after.
    expect((int) config('queue.connections.long.retry_after'))->toBe(1860);
});

test('the video timeout chain is consistent', function () {
    $jobTimeout = (int) (new ReflectionClass(ProcessUploadedVideoJob::class))
        ->getAttributes(Timeout::class)[0]
        ->newInstance()
        ->timeout;

    $videoSupervisor = (int) config('horizon.defaults.supervisor-video.timeout');
    $ffmpeg = (int) config('laravel-ffmpeg.timeout');
    $maxDuration = (int) config('media.video.max_duration');

    // С18/С32: ffmpeg не должен пережить job и супервизор, а лимит длительности
    // должен быть заметно меньше таймаута транскода.
    expect($ffmpeg)->toBeLessThanOrEqual($jobTimeout)
        ->and($jobTimeout)->toBeLessThanOrEqual($videoSupervisor)
        ->and($maxDuration)->toBeLessThan($ffmpeg);
});
