<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\FlaggedPostDetail;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Сводка для модераторов и администраторов.
 *
 * Решение владельца 2026-11-28: Dashboard остаётся (не удаляем), но доступен
 * только стаффу и показывает статистику, а не заглушку стартер-кита.
 */
final class DashboardController extends Controller
{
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
                'queue' => $this->queueSize(),
            ],
        ]);
    }

    /**
     * Размер очереди задач; `null`, если драйвер не умеет считать (например, sync).
     */
    private function queueSize(): ?int
    {
        try {
            return Queue::size();
        } catch (Throwable) {
            return null;
        }
    }
}
