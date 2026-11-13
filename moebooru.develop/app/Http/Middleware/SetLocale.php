<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Устанавливает язык приложения (TZ_AI 1.3, п. 1.3).
 *
 * Заготовка: приоритет — язык пользователя (`users.locale`, поле появится на AI-Фазе 2),
 * иначе — язык из config('app.locale'). Значение проверяется по config('app.available_locales').
 * Переключение языка в интерфейсе (сохранение в user_settings) — AI-Фаза 7.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // `users.locale` появится в миграциях AI-Фазы 2; до этого getAttribute() вернёт null.
        $user = $request->user();
        $locale = $user?->getAttribute('locale') ?? config('app.locale');

        if (is_string($locale) && in_array($locale, config('app.available_locales', ['ru', 'en']), true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
