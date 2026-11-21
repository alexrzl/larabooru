<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsDailyAggregate;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Аналитика (AI-Фаза 7.11): дашборд-заглушка — счётчики домена и последние
 * агрегаты (`analytics_daily_aggregates`). Полные графики — Фаза 8.
 *
 * Доступ — `analytics.view` (право админа).
 */
final class AdminAnalyticsController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('analytics.view'), 403);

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

        return Inertia::render('admin/analytics/Dashboard', [
            'totals' => [
                'posts' => Post::query()->count(),
                'users' => User::query()->count(),
                'comments' => Comment::query()->count(),
                'tags' => Tag::query()->count(),
            ],
            'aggregates' => $aggregates,
        ]);
    }
}
