<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Health-check (docs/dev-phase-01.md 1.4.3, TZ_DEVELOPER.md Фаза 12).
 *
 * Проверяет PostgreSQL (SELECT 1), Redis (PING — только если реально используется),
 * свободное место под медиа и размер очереди по умолчанию.
 * Ответ: 200 {"status":"ok",...} либо 503 {"status":"fail",...}.
 */
class HealthController extends Controller
{
    /** Минимальный запас свободного места на диске медиа, МБ. */
    private const int MIN_FREE_DISK_MB = 1024;

    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'disk' => $this->checkDisk(),
            'queue' => $this->checkQueue(),
        ];

        $healthy = ! in_array(false, array_column($checks, 'ok'), true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'fail',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        try {
            DB::select('select 1');

            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkRedis(): array
    {
        $inUse = in_array('redis', [
            config('session.driver'),
            config('cache.default'),
            config('queue.default'),
        ], true);

        if (! $inUse) {
            return ['ok' => true, 'skipped' => 'redis не используется в этом окружении'];
        }

        try {
            Redis::connection()->ping();

            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDisk(): array
    {
        $mediaPath = storage_path('app/media');
        $free = @disk_free_space(is_dir($mediaPath) ? $mediaPath : storage_path());

        if ($free === false) {
            return ['ok' => false, 'error' => 'не удалось определить свободное место'];
        }

        $freeMb = (int) round($free / 1024 / 1024);

        return [
            'ok' => $freeMb >= self::MIN_FREE_DISK_MB,
            'free_mb' => $freeMb,
            'min_free_mb' => self::MIN_FREE_DISK_MB,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkQueue(): array
    {
        try {
            return ['ok' => true, 'size' => Queue::size()];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
