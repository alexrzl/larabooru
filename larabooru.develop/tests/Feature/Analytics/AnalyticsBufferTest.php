<?php

use App\Services\Analytics\AnalyticsBuffer;
use Illuminate\Support\Facades\Redis;

/**
 * G3 ревью 2026-12-12: буфер аналитики в Redis.
 *
 * Redis-соединение подменяется моком: локальный PHP может быть без phpredis,
 * а проверяем логику (ключ, JSON, границы пачки, fallback на исключение).
 */
beforeEach(function () {
    config(['analytics.buffer.key' => 'analytics:buffer', 'analytics.buffer.chunk' => 500]);
});

test('push appends a json event to the redis list', function () {
    $connection = Mockery::mock();
    $connection->shouldReceive('rpush')
        ->once()
        ->with('analytics:buffer', Mockery::on(function (string $payload): bool {
            $decoded = json_decode($payload, true);

            return $decoded['event_type'] === 'posts.viewed'
                && $decoded['properties'] === ['post_ulid' => 'ABC'];
        }))
        ->andReturn(1);

    Redis::shouldReceive('connection')->once()->andReturn($connection);

    expect(app(AnalyticsBuffer::class)->push([
        'event_type' => 'posts.viewed',
        'properties' => ['post_ulid' => 'ABC'],
    ]))->toBeTrue();
});

test('drain takes a batch and trims the list', function () {
    $connection = Mockery::mock();
    $connection->shouldReceive('lrange')
        ->once()
        ->with('analytics:buffer', 0, 1)
        ->andReturn([
            json_encode(['event_type' => 'posts.viewed']),
            json_encode(['event_type' => 'searches.count']),
        ]);
    $connection->shouldReceive('ltrim')->once()->with('analytics:buffer', 2, -1);

    Redis::shouldReceive('connection')->andReturn($connection);

    expect(app(AnalyticsBuffer::class)->drain(2))
        ->toBe([
            ['event_type' => 'posts.viewed'],
            ['event_type' => 'searches.count'],
        ]);
});

test('a broken payload is skipped instead of failing the flush', function () {
    $connection = Mockery::mock();
    $connection->shouldReceive('lrange')->once()->andReturn(['not-json', json_encode(['event_type' => 'ok'])]);
    $connection->shouldReceive('ltrim')->once();

    Redis::shouldReceive('connection')->andReturn($connection);

    expect(app(AnalyticsBuffer::class)->drain(10))->toBe([['event_type' => 'ok']]);
});

test('an unavailable redis makes push fall back instead of throwing', function () {
    Redis::shouldReceive('connection')->andThrow(new RuntimeException('redis is down'));

    expect(app(AnalyticsBuffer::class)->push(['event_type' => 'posts.viewed']))->toBeFalse();
});
