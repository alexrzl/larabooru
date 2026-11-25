<?php

use App\Jobs\ProcessUploadedVideoJob;
use Illuminate\Queue\Attributes\Timeout;

/**
 * С32 пост-ревью 2026-11-23: `retry_after` обязан быть больше самого долгого
 * horizon-таймаута, иначе Redis вернёт выполняющуюся задачу в очередь.
 */
test('redis retry_after is greater than every horizon supervisor timeout', function () {
    $retryAfter = (int) config('queue.connections.redis.retry_after');

    $timeouts = [];

    foreach ((array) config('horizon.defaults', []) as $supervisor) {
        if (is_array($supervisor)) {
            $timeouts[] = (int) ($supervisor['timeout'] ?? 0);
        }
    }

    foreach ((array) config('horizon.environments', []) as $environment) {
        foreach ((array) $environment as $supervisor) {
            if (is_array($supervisor)) {
                $timeouts[] = (int) ($supervisor['timeout'] ?? 0);
            }
        }
    }

    expect($retryAfter)->toBeGreaterThan(max($timeouts));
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
