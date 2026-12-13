<?php

use App\Jobs\FlushAnalyticsBufferJob;
use App\Jobs\RecordAnalyticsEventJob;
use App\Models\AnalyticsEvent;
use App\Services\Analytics\AnalyticsBufferContract;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;

/**
 * G3 ревью 2026-12-12: события копятся в буфере и пачкой пишутся джобой;
 * `AnalyticsService` при недоступном Redis откатывается на очередь.
 */
test('the flush job inserts buffered events in one batch', function () {
    $buffer = Mockery::mock(AnalyticsBufferContract::class);
    $buffer->shouldReceive('drain')->once()->with(500)->andReturn([
        [
            'event_type' => 'posts.viewed',
            'user_id' => null,
            'subject_type' => 'posts',
            'subject_id' => 7,
            'properties' => ['post_ulid' => 'ABC'],
            'session_hash' => 'sess',
            'ip_hash' => 'ip',
            'created_at' => '2026-12-13 10:00:00',
        ],
        [
            'event_type' => 'searches.count',
            'properties' => ['query' => 'cat'],
            'created_at' => '2026-12-13 10:00:01',
        ],
    ], []);

    (new FlushAnalyticsBufferJob)->handle($buffer);

    $events = AnalyticsEvent::query()->orderBy('id')->get();

    expect($events)->toHaveCount(2)
        ->and($events[0]->event_type)->toBe('posts.viewed')
        ->and($events[0]->subject_id)->toBe(7)
        ->and($events[0]->properties)->toBe(['post_ulid' => 'ABC'])
        ->and($events[1]->event_type)->toBe('searches.count');
});

test('the buffer is flushed every minute from the schedule', function () {
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('flush-analytics-buffer');
});

test('analytics are buffered when redis is available', function () {
    config(['analytics.buffer.enabled' => true]);

    Bus::fake([RecordAnalyticsEventJob::class]);

    $buffer = Mockery::mock(AnalyticsBufferContract::class);
    $buffer->shouldReceive('push')
        ->once()
        ->with(Mockery::on(fn (array $row): bool => $row['event_type'] === 'posts.viewed'))
        ->andReturnTrue();

    (new AnalyticsService($buffer))->track('posts.viewed', ['post_ulid' => 'ABC']);

    Bus::assertNotDispatched(RecordAnalyticsEventJob::class);
});

test('analytics fall back to the queued job when the buffer is unavailable', function () {
    config(['analytics.buffer.enabled' => true]);

    Bus::fake([RecordAnalyticsEventJob::class]);

    $buffer = Mockery::mock(AnalyticsBufferContract::class);
    $buffer->shouldReceive('push')->once()->andReturnFalse();

    (new AnalyticsService($buffer))->track('posts.viewed', ['post_ulid' => 'ABC']);

    Bus::assertDispatched(RecordAnalyticsEventJob::class);
});
