<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsDailyAggregate;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\Media\MediaUrl;
use App\Support\Posts\PostUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Аналитика в админке (TZ_DEVELOPER.md, ФАЗА 8.3).
 *
 * Дашборд читает агрегаты (`analytics_daily_aggregates`) за выбранный период:
 * серии по дням для постов/просмотров/комментариев/пользователей, топ-20 тегов
 * и топ-10 постов по score. Доступ — право `analytics.view`.
 */
final class AdminAnalyticsController extends Controller
{
    /** @var list<string> */
    private const METRICS = ['posts.uploaded', 'posts.viewed', 'comments.posted', 'users.registered', 'searches.count'];

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('analytics.view'), 403);

        $maxDays = (int) config('analytics.dashboard.max_days', 365);
        $days = min($maxDays, max(1, (int) $request->query('days', config('analytics.dashboard.default_days', 30))));

        $to = CarbonImmutable::today();
        $from = $to->subDays($days - 1);

        // Произвольный период: `?from=Y-m-d&to=Y-m-d` (длиннее лимита — обрезаем).
        $fromQuery = $request->query('from');
        $toQuery = $request->query('to');

        if (is_string($fromQuery) && is_string($toQuery) && $fromQuery !== '' && $toQuery !== '') {
            $from = CarbonImmutable::parse($fromQuery)->startOfDay();
            $to = CarbonImmutable::parse($toQuery)->startOfDay();

            if ($from->greaterThan($to)) {
                [$from, $to] = [$to, $from];
            }

            $days = (int) $from->diffInDays($to) + 1;

            if ($days > $maxDays) {
                $from = $to->subDays($maxDays - 1);
                $days = $maxDays;
            }
        }

        $rows = AnalyticsDailyAggregate::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('dimension', '')
            ->whereIn('metric', self::METRICS)
            ->get(['date', 'metric', 'value']);

        /** @var array<string, array<string, int>> $byDate */
        $byDate = [];

        foreach ($rows as $row) {
            // `date` может прийти как Carbon или как строка с временем —
            // приводим к `Y-m-d`, иначе ключ не совпадёт с днём серии.
            $date = CarbonImmutable::parse((string) $row->date)->toDateString();
            $byDate[$date][(string) $row->metric] = (int) $row->value;
        }

        $series = [];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $series[] = [
                'date' => $key,
                'posts' => $byDate[$key]['posts.uploaded'] ?? 0,
                'views' => $byDate[$key]['posts.viewed'] ?? 0,
                'comments' => $byDate[$key]['comments.posted'] ?? 0,
                'users' => $byDate[$key]['users.registered'] ?? 0,
                'searches' => $byDate[$key]['searches.count'] ?? 0,
            ];
        }

        $sum = static fn (string $metric): int => (int) array_sum(array_map(
            static fn (array $point): int => (int) $point[$metric],
            $series,
        ));

        return Inertia::render('admin/analytics/Dashboard', [
            'period' => ['days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'series' => $series,
            'totals' => [
                'posts' => Post::query()->count(),
                'users' => User::query()->count(),
                'comments' => Comment::query()->count(),
                'tags' => Tag::query()->count(),
                'period_posts' => $sum('posts'),
                'period_views' => $sum('views'),
                'period_comments' => $sum('comments'),
                'period_users' => $sum('users'),
                'period_searches' => $sum('searches'),
            ],
            'topTags' => Cache::remember(
                'analytics:top-tags',
                now()->addMinutes(5),
                static fn (): array => Tag::query()
                    ->orderByDesc('post_count')
                    ->orderBy('name')
                    ->limit((int) config('analytics.dashboard.top_tags', 20))
                    ->get(['name', 'category', 'post_count'])
                    ->map(static fn (Tag $tag): array => [
                        'name' => (string) $tag->name,
                        'category' => (string) $tag->category,
                        'post_count' => (int) $tag->post_count,
                    ])
                    ->all(),
            ),
            'topPosts' => Post::query()
                ->where('status', Post::STATUS_ACTIVE)
                ->with('files')
                ->orderByDesc('score')
                ->orderByDesc('id')
                ->limit((int) config('analytics.dashboard.top_posts', 10))
                ->get()
                ->map(static fn (Post $post): array => [
                    'id' => (int) $post->getKey(),
                    'ulid' => (string) $post->ulid,
                    // Гибридный адрес (D-1): публичный активный — по id,
                    // непубличный — по ULID.
                    'url' => PostUrl::path($post),
                    'score' => (int) $post->score,
                    'rating' => (string) $post->rating,
                    'preview' => MediaUrl::preview($post),
                    'created_at' => $post->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }
}
