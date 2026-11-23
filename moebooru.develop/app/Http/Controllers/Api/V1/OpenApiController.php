<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Документация API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7).
 *
 * Вместо `knuckleswtf/scribe` (нужен `composer require` с сетью, ADR-0024)
 * спецификация строится из зарегистрированных маршрутов `api/v1/*`:
 * путь, метод, группа (по первому сегменту), требуемая авторизация.
 * HTML-страница `/docs` рендерится без внешних CDN.
 */
final class OpenApiController extends Controller
{
    public function spec(): JsonResponse
    {
        $paths = [];

        foreach ($this->apiRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));

            foreach ($methods as $method) {
                $paths[$uri][strtolower($method)] = [
                    'tags' => [$this->tag($route)],
                    'summary' => $route->getName() ?? $uri,
                    'security' => $this->security($route),
                    'responses' => ['200' => ['description' => 'Успешный ответ']],
                ];
            }
        }

        ksort($paths);

        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => (string) config('app.name').' API v1',
                'version' => '1.0.0',
                'description' => 'Сгенерировано из маршрутов; коды ответов и примеры — в docs/api-v1.md.',
            ],
            'servers' => [['url' => (string) config('app.url').'/api/v1']],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
            ],
            'paths' => $paths,
        ]);
    }

    public function docs(): Response
    {
        $rows = '';

        foreach ($this->apiRoutes() as $route) {
            $methods = implode(', ', array_map('strtoupper', array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']))));
            $auth = $this->security($route) === [] ? 'публично' : 'токен';
            $rows .= sprintf(
                '<tr><td><code>%s</code></td><td><code>/%s</code></td><td>%s</td><td>%s</td></tr>',
                htmlspecialchars($methods, ENT_QUOTES),
                htmlspecialchars(ltrim($route->uri(), '/'), ENT_QUOTES),
                htmlspecialchars($this->tag($route), ENT_QUOTES),
                $auth,
            );
        }

        $html = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
            .'<title>API v1 — '.htmlspecialchars((string) config('app.name'), ENT_QUOTES).'</title>'
            .'<style>body{font:14px/1.5 system-ui,sans-serif;margin:2rem;color:#111}table{border-collapse:collapse}'
            .'td,th{border:1px solid #ddd;padding:.35rem .6rem;text-align:left}code{font-family:ui-monospace,monospace}'
            .'a{color:#0b5}</style></head><body>'
            .'<h1>API v1</h1>'
            .'<p>Спецификация: <a href="/api/v1/openapi.json">/api/v1/openapi.json</a> · каталог: '
            .'<a href="/docs/api-v1.md">docs/api-v1.md</a></p>'
            .'<table><thead><tr><th>Методы</th><th>Путь</th><th>Группа</th><th>Доступ</th></tr></thead>'
            .'<tbody>'.$rows.'</tbody></table></body></html>';

        return response($html);
    }

    /**
     * @return list<Route>
     */
    private function apiRoutes(): array
    {
        /** @var list<Route> $routes */
        $routes = array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/'),
        ));

        usort($routes, static fn (Route $a, Route $b): int => strcmp($a->uri(), $b->uri()));

        return $routes;
    }

    private function tag(Route $route): string
    {
        $segments = explode('/', $route->uri());

        return (string) ($segments[2] ?? 'root');
    }

    /**
     * @return list<array<string, list<string>>>
     */
    private function security(Route $route): array
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'auth:')) {
                return [['bearerAuth' => []]];
            }
        }

        return [];
    }
}
