<?php

namespace App\Http\Middleware;

use App\Support\Realtime\ReverbClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Заголовки безопасности (TZ_DEVELOPER.md 9.3).
 *
 * Ставит CSP (`config/security.php`), `X-Frame-Options`, `X-Content-Type-Options`,
 * `Referrer-Policy`, `Permissions-Policy` и — только по HTTPS в prod — HSTS.
 * В local в CSP добавляются источники Vite (5173) и Reverb (8080), иначе
 * dev-сервер не подключит HMR/WebSocket.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ((array) config('security.headers', []) as $name => $value) {
            $response->headers->set((string) $name, (string) $value, true);
        }

        $csp = $this->contentSecurityPolicy($request);

        if ($csp !== '') {
            $header = (bool) config('security.csp.report_only', false)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';

            $response->headers->set($header, $csp, true);
        }

        if ($this->shouldSendHsts($request)) {
            $hsts = 'max-age='.(int) config('security.hsts.max_age', 31536000);

            if ((bool) config('security.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }

            $response->headers->set('Strict-Transport-Security', $hsts, true);
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        /** @var array<string, list<string>> $directives */
        $directives = (array) config('security.csp.directives', []);

        if (app()->environment('local')) {
            /** @var array<string, list<string>> $local */
            $local = (array) config('security.csp.local', []);

            foreach ($local as $directive => $sources) {
                $directives[$directive] = array_values(array_unique([
                    ...($directives[$directive] ?? []),
                    ...$sources,
                ]));
            }
        }

        // D10 ревью 2026-11-28: Reverb живёт на отдельном origin/порту, и
        // `connect-src 'self'` блокировал WebSocket. Источник считается из
        // runtime-конфига клиента (тот же, что уходит в мета-тег `reverb-config`).
        $directives['connect-src'] = array_values(array_unique([
            ...($directives['connect-src'] ?? []),
            ...ReverbClient::connectSources($request),
        ]));

        $parts = [];

        foreach ($directives as $directive => $sources) {
            $parts[] = $directive.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    private function shouldSendHsts(Request $request): bool
    {
        return (bool) config('security.hsts.enabled', true)
            && app()->isProduction()
            && $request->isSecure();
    }
}
