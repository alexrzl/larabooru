<?php

use App\Support\Database\AfterCommit;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue as QueueFacade;

/**
 * Шаг 3 ревью 2026-12-12 (B2): события и джобы — после коммита транзакции;
 * инвалидация кэша из транзакции откладывается до коммита.
 *
 * Поведение «джоба/событие не уходит до коммита» здесь не проверяется: `Queue::fake()`
 * и `Event::fake()` обходят `enqueueUsing()`/`DatabaseTransactionsManager`, а реальный
 * коммит в `RefreshDatabase` невозможен (транзакция теста откатывается). Проверяем
 * конфиг, фактический `dispatchAfterCommit` у соединений и решение хелпера.
 */
test('queue connections are configured to dispatch after commit', function () {
    expect(config('queue.connections.database.after_commit'))->toBeTrue()
        ->and(config('queue.connections.redis.after_commit'))->toBeTrue();

    $property = new ReflectionProperty(Queue::class, 'dispatchAfterCommit');
    $property->setAccessible(true);

    expect($property->getValue(QueueFacade::connection('database')))->toBeTrue()
        ->and($property->getValue(QueueFacade::connection('redis')))->toBeTrue();
});

test('the after commit helper runs immediately in tests', function () {
    $hit = false;

    AfterCommit::run(function () use (&$hit): void {
        $hit = true;
    });

    expect($hit)->toBeTrue()
        ->and(AfterCommit::shouldDefer())->toBeFalse();
});

test('the after commit helper defers inside a transaction outside tests', function () {
    app()['env'] = 'production';

    try {
        // Явная транзакция — не полагаемся на транзакцию `RefreshDatabase`.
        DB::transaction(function (): void {
            expect(AfterCommit::shouldDefer())->toBeTrue();
        });
    } finally {
        app()['env'] = 'testing';
    }
});
