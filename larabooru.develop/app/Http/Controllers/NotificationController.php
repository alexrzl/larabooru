<?php

namespace App\Http\Controllers;

use App\Http\Resources\JsonApi\NotificationResource;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Уведомления в интерфейсе: страница `/notifications` и отметка «прочитано».
 *
 * Список и счётчик в шапке приходят shared-prop `notifications` (последние 10).
 * Страница отдаёт полный список с пагинацией и фильтром «Непрочитанные»
 * (волна 7, 2026-12-01).
 */
final class NotificationController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            // Маршрут под `auth`; ветка нужна для типизации и на случай смены групп.
            abort(401);
        }

        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        // Сортировка (`latest()`) уже внутри `notifications()`/`unreadNotifications()`.
        $notifications = ($filter === 'unread'
            ? $user->unreadNotifications()
            : $user->notifications())
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('notifications/Index', [
            'notifications' => PaginationProps::wrap($notifications, NotificationResource::class),
            'filters' => ['filter' => $filter],
            // При `filter=unread` счётчик уже посчитан пагинатором — второй запрос не нужен.
            'unread' => $filter === 'unread'
                ? (int) $notifications->total()
                : $user->unreadNotifications()->count(),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()?->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        // Скоуп по своим уведомлениям: чужой UUID — 404, а не «тихо прочитали».
        $found = $request->user()
            ?->notifications()
            ->whereKey($notification)
            ->first();

        if ($found === null) {
            abort(404);
        }

        $found->markAsRead();

        return back();
    }
}
