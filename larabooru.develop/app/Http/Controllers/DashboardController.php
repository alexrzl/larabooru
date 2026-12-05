<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsDailyAggregate;
use App\Models\Comment;
use App\Models\FlaggedPostDetail;
use App\Models\JobTask;
use App\Models\Post;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Сводка для модераторов и администраторов (волна 2, расширена волной 16).
 *
 * Решение владельца 2026-11-28: Dashboard остаётся (не удаляем), доступен только
 * стаффу и показывает статистику, а не заглушку стартер-кита. Волна 16 добавила
 * график активности за период (агрегаты аналитики) и панель очередей.
 *
 * Horizon по Redis не читаем: только ссылка и гейт `viewHorizon` (зона
 * разработчика — см. TZ_AI, границы AI).
 */
final class DashboardController extends Controller
{
    /** Метрики агрегатов для графика активности (те же, что у `/admin/analytics`). */
    private const ACTIVITY_METRICS = ['posts.uploaded', 'posts.viewed', 'comments.posted', 'users.registered'];

    public function index(Request $request): Response
    {
        Gate::authorize('moderation.view.queue');

        // Один запрос вместо четырёх: статусы постов считаются группировкой.
        $posts = Post::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $countByStatus = static fn (string $status): int => (int) ($posts[$status] ?? 0);

        return Inertia::render('Dashboard', [
            'stats' => [
                'posts' => [
                    'total' => (int) $posts->sum(),
                    'active' => $countByStatus(Post::STATUS_ACTIVE),
                    'pending' => $countByStatus(Post::STATUS_PENDING),
                    'flagged' => $countByStatus(Post::STATUS_FLAGGED),
                    'deleted' => $countByStatus(Post::STATUS_DELETED),
                ],
                'comments' => [
                    'total' => Comment::query()->count(),
                    'spam' => Comment::query()->where('is_spam', true)->count(),
                ],
                'users' => User::query()->count(),
                'flags' => FlaggedPostDetail::query()->where('is_resolved', false)->count(),
            ],
            'activity' => $this->activity(),
            'queues' => $this->queues(),
            'can' => [
                'view_horizon' => Gate::allows('viewHorizon'),
            ],
        ]);
    }

    /**
     * Активность по дням периода: посты, просмотры, комментарии, регистрации.
     *
     * Серия дополняется нулями на каждый день: пропуск в агрегатах не должен
     * «сжимать» график. Пустая аналитика — ноль везде (UI покажет подсказку).
     *
     * @return array{days: int, from: string, to: string, series: list<array{date: string, posts: int, views: int, comments: int, users: int}>}
     */
    private function activity(): array
    {
        $days = min(90, max(1, (int) config('dashboard.activity_days', 14)));
        $to = CarbonImmutable::today();
        $from = $to->subDays($days - 1);

        $rows = AnalyticsDailyAggregate::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('dimension', '')
            ->whereIn('metric', self::ACTIVITY_METRICS)
            ->get(['date', 'metric', 'value']);

        /** @var array<string, array<string, int>> $byDate */
        $byDate = [];

        foreach ($rows as $row) {
            // `date` может прийти Carbon или строкой с временем — приводим к
            // `Y-m-d`, иначе ключ не совпадёт с днём серии.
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
            ];
        }

        return [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'series' => $series,
        ];
    }

    /**
     * Размеры очередей и задачи, которые упали.
     *
     * `Queue::size()` может бросить при сбое драйвера (Redis недоступен и т.п.) —
     * тогда размер этой очереди `null`, страница жива. `sync` не бросает и
     * возвращает `0` — это валидный размер (см. `SyncQueue::size()`).
     *
     * @return array{items: list<array{name: string, size: int|null}>, total: int|null, failed: int|null, tasks: array{pending: int, failed: int}}
     */
    private function queues(): array
    {
        $items = [];

        foreach ((array) config('dashboard.queues', []) as $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            try {
                $size = (int) Queue::size($name);
            } catch (Throwable) {
                $size = null;
            }

            $items[] = ['name' => $name, 'size' => $size];
        }

        $known = array_filter(
            array_column($items, 'size'),
            static fn (?int $size): bool => $size !== null,
        );

        try {
            $failed = (int) DB::table('failed_jobs')->count();
        } catch (Throwable) {
            $failed = null;
        }

        return [
            'items' => $items,
            'total' => $known === [] ? null : (int) array_sum($known),
            'failed' => $failed,
            'tasks' => [
                'pending' => JobTask::query()->where('status', JobTask::STATUS_PENDING)->count(),
                'failed' => JobTask::query()->where('status', JobTask::STATUS_FAILED)->count(),
            ],
        ];
    }
}
