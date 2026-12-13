<?php

use App\Jobs\ProcessUploadedVideoJob;
use Illuminate\Queue\Attributes\Timeout;

/**
 * B21 / §1.6 плана 2026-11-28 + G4 ревью 2026-12-12: `retry_after` соединения
 * обязан быть больше таймаута любого супервизора, который с него читает.
 * Длинные задачи (видео, теги) живут на `long`; короткие очереди повторяются
 * быстро и не должны ждать 31 минуту.
 */
test('every queue connection outlives the timeouts of its supervisors', function () {
    foreach ((array) config('horizon.defaults', []) as $supervisor) {
        if (! is_array($supervisor)) {
            continue;
        }

        $connection = (string) ($supervisor['connection'] ?? 'redis');
        $timeout = (int) ($supervisor['timeout'] ?? 0);

        expect((int) config("queue.connections.{$connection}.retry_after"))
            ->toBeGreaterThan($timeout, "queue.connections.{$connection}.retry_after");
    }
});

test('the video job fits into the long connection retry window', function () {
    $jobTimeout = (int) (new ReflectionClass(ProcessUploadedVideoJob::class))
        ->getAttributes(Timeout::class)[0]
        ->newInstance()
        ->timeout;

    expect($jobTimeout)->toBeLessThanOrEqual((int) config('queue.connections.long.retry_after'));
});
