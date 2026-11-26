<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Уведомления в интерфейсе (колокольчик в шапке).
 *
 * Список и счётчик приходят shared-prop `notifications`; здесь — только
 * отметка «прочитано», чтобы не плодить GET-эндпоинты.
 */
final class NotificationController extends Controller
{
    public function readAll(Request $request): RedirectResponse
    {
        $request->user()?->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $request->user()
            ?->notifications()
            ->whereKey($notification)
            ->update(['read_at' => now()]);

        return back();
    }
}
