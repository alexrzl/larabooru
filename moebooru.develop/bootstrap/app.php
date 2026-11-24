<?php

use App\Http\Middleware\EnsureApiAbility;
use App\Http\Middleware\EnsureApiReadAccess;
use App\Http\Middleware\EnsureUserIsNotBanned;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveOptionalApiUser;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleAuthRoutes;
use App\Http\Middleware\TrackPageView;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Broadcast-каналы + маршрут авторизации `/broadcasting/auth` (TZ_DEVELOPER.md 6,
    // ADR-0003). Middleware `web` — сессионная аутентификация Inertia; broadcast-события
    // и настройка Reverb — Фаза 5 разработчика.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['web']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Доверяем прокси (С1 пост-ревью): приложение живёт за nginx, и без этого
        // `$request->ip()` возвращал IP контейнера nginx — все гости делили один
        // лимит 60/мин, а per-IP лимиты login (5/мин) и register/forgot (3/час)
        // становились глобальными. nginx обязан пробрасывать X-Forwarded-For/-Proto
        // (`docker/nginx/default.conf`), иначе доверие бесполезно. Приложение
        // доступно только через nginx (внутренние порты не публикуются).
        $middleware->trustProxies(at: '*');

        // Валидация Host (С3): подмена Host отравляла абсолютные ссылки (сброс
        // пароля, подтверждение e-mail). Разрешены APP_URL и локальные адреса стенда.
        $middleware->trustHosts(at: [
            'localhost',
            '127.0.0.1',
        ]);

        // Cookie темы не шифруются: их читает Blade-шаблон для первичной отрисовки
        // (`appearance` — день/ночь, `color_scheme` — палитра, ADR-0022).
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'color_scheme']);

        // Алиасы: `not-banned` — блокировка забаненных пользователей (TZ_DEVELOPER.md 2.1, 6.5);
        // role/permission/role_or_permission — spatie/laravel-permission (с Laravel 11
        // пакет не регистрирует их сам, это делается здесь).
        $middleware->alias([
            'not-banned' => EnsureUserIsNotBanned::class,
            'ability' => EnsureApiAbility::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            EnsureUserIsNotBanned::class,
            SecurityHeaders::class,
            ThrottleAuthRoutes::class,
            HandleInertiaRequests::class,
            TrackPageView::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // API (Д3/С8/С10 пост-ревью): сначала разрешаем пользователя по токену, если он
        // есть (публичное чтение остаётся публичным), затем применяем флаг `api.public_read`.
        $middleware->api(append: [
            ResolveOptionalApiUser::class,
            EnsureApiReadAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
