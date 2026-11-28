<?php

use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\File;

/**
 * B21 / §1.6 плана 2026-11-28: `retry_after` любого соединения очереди обязан
 * быть строго больше самого долгого таймаута джоба. Иначе брокер вернёт задачу
 * в очередь, пока она ещё выполняется (дубли видео-транскода), и следующий
 * воркер возьмётся за неё одновременно с первым.
 */
test('every queue connection with retry_after outlives the slowest job', function () {
    $slowest = slowestQueueTimeout();

    // Видео-транскод — 1800 с; страховка от случайного «0» из конфига.
    expect($slowest)->toBeGreaterThanOrEqual(1800);

    foreach ((array) config('queue.connections', []) as $name => $connection) {
        if (! is_array($connection) || ! array_key_exists('retry_after', $connection)) {
            continue;
        }

        expect((int) $connection['retry_after'])
            ->toBeGreaterThan($slowest, "queue.connections.{$name}.retry_after должен быть больше {$slowest} с");
    }
});

test('database queue retry_after covers the video job', function () {
    expect((int) config('queue.connections.database.retry_after'))->toBeGreaterThanOrEqual(1860);
});

/**
 * Самый долгий таймаут среди джобов приложения (`#[Timeout]`) и супервизоров
 * Horizon (`config/horizon.php`), сек.
 */
function slowestQueueTimeout(): int
{
    $jobTimeouts = collect(File::allFiles(app_path('Jobs')))
        ->map(fn ($file): string => 'App\\Jobs\\'.str_replace(
            ['/', '\\', '.php'],
            ['\\', '\\', ''],
            $file->getRelativePathname(),
        ))
        ->filter(fn (string $class): bool => class_exists($class))
        ->map(function (string $class): int {
            $attributes = (new ReflectionClass($class))->getAttributes(Timeout::class);

            return $attributes === [] ? 0 : (int) $attributes[0]->newInstance()->timeout;
        });

    $horizonTimeouts = collect(config('horizon.defaults', []))
        ->map(fn ($supervisor): int => is_array($supervisor) ? (int) ($supervisor['timeout'] ?? 0) : 0)
        ->merge(
            collect(config('horizon.environments', []))
                ->flatMap(fn ($environment): array => is_array($environment)
                    ? collect($environment)
                        ->map(fn ($supervisor): int => is_array($supervisor) ? (int) ($supervisor['timeout'] ?? 0) : 0)
                        ->all()
                    : [])
        );

    return (int) $jobTimeouts->merge($horizonTimeouts)->max();
}
