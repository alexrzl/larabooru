<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\JobTaskResource;
use App\Models\AnalyticsDailyAggregate;
use App\Models\JobTask;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin API v1: задачи очереди и аналитика (TZ_DEVELOPER.md 7.2, AI-Фаза 7).
 *
 * Только стафф (`ability:admin`). Задачи — с прогрессом и ошибкой (`JobTaskResource`,
 * payload виден стаффу); аналитика — счётчики домена + последние агрегаты,
 * как на веб-дашборде (полные графики — Фаза 8 разработчика).
 */
final class AdminTaskController extends Controller
{
    private const PER_PAGE = 50;

    private const MAX_PER_PAGE = 200;

    public function jobs(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $jobs = JobTask::query()
            ->with('user')
            ->when($request->query('status') !== null, fn ($query) => $query->where('status', (string) $request->query('status')))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $jobs->getCollection()
                ->map(fn (JobTask $job): array => (new JobTaskResource($job))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'per_page' => $jobs->perPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    public function analytics(): JsonResponse
    {
        $aggregates = AnalyticsDailyAggregate::query()
            ->orderByDesc('date')
            ->orderBy('metric')
            ->limit(50)
            ->get(['date', 'metric', 'dimension', 'value'])
            ->map(static fn (AnalyticsDailyAggregate $row): array => [
                'date' => (string) $row->date,
                'metric' => (string) $row->metric,
                'dimension' => (string) $row->dimension,
                'value' => (int) $row->value,
            ])
            ->all();

        return response()->json([
            'totals' => [
                'posts' => Post::query()->count(),
                'users' => User::query()->count(),
                'tags' => Tag::query()->count(),
            ],
            'aggregates' => $aggregates,
        ]);
    }
}
