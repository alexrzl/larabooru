<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limiting для маршрутов Fortify, у которых нет встроенного лимитера
 * (TZ_DEVELOPER.md 9.2, docs/dev-phase-02.md 2.1).
 *
 * Fortify сам ограничивает только `login`, `two-factor`, `passkeys` и `verification`,
 * поэтому `POST /register` и `POST /forgot-password` ограничиваются этим middleware:
 *   - `POST /register`        → лимитер `register` (3/час по IP);
 *   - `POST /forgot-password` → лимитер `password-email` (3/час по IP).
 */
class ThrottleAuthRoutes
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $limiter = match (true) {
            $request->isMethod('POST') && $request->is('register') => 'register',
            $request->isMethod('POST') && $request->is('forgot-password') => 'password-email',
            default => null,
        };

        return $limiter === null
            ? $next($request)
            : $this->throttle->handle($request, $next, $limiter);
    }
}
