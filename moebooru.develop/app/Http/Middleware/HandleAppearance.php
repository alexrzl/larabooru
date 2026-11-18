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
        // применились до гидрации (без мигания). См. ADR-0022.
        View::share('appearance', $request->cookie('appearance') ?? 'system');
        View::share('colorScheme', $request->cookie('color_scheme') ?? 'default');

        return $next($request);
    }
}
