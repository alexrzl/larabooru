<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Значения читает `resources/views/app.blade.php`, чтобы тема и палитра
        // применились до гидратации (без мигания). См. ADR-0022.
        //
        // Н10 пост-ревью 2026-11-23: cookie приходит от клиента, поэтому её
        // значение проверяется по allowlist из `config/appearance.php`; иначе
        // произвольная строка попадала в атрибуты `<html>`.
        //
        // Cookie с именем-массивом (`?appearance[]=dark`) PHP разбирает в массив,
        // а `(string)` на массиве даёт warning «Array to string conversion» —
        // поэтому берём только строку.
        $appearance = $request->cookie('appearance');
        $colorScheme = $request->cookie('color_scheme');

        $appearance = is_string($appearance) ? $appearance : '';
        $colorScheme = is_string($colorScheme) ? $colorScheme : '';

        View::share('appearance', in_array($appearance, (array) config('appearance.appearances', []), true)
            ? $appearance
            : (string) config('appearance.default_appearance', 'system'));

        View::share('colorScheme', in_array($colorScheme, (array) config('appearance.color_schemes', []), true)
            ? $colorScheme
            : (string) config('appearance.default_color_scheme', 'default'));

        return $next($request);
    }
}
