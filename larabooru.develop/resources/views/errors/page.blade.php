@php
    $appName = config('app.name', 'Larabooru');
    // str_split('') возвращает [], и `$i % count($digits)` делило бы на ноль при
    // прямом рендере вью без кода.
    $digits = str_split((string) $code) ?: ['0'];

    // 429 → `ThrottleRequests` пишет Retry-After секундами, 503 → `artisan down --retry=N`.
    // Значение может быть и HTTP-датой (`down --retry="20:00"`) — тогда блока нет.
    $retryAfter = null;
    if (isset($exception) && method_exists($exception, 'getHeaders')) {
        $raw = $exception->getHeaders()['Retry-After'] ?? null;
        $retryAfter = is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }
    // Полоса и автообновление ограничиваются 5 минутами: при часовом лимите
    // перезагрузка каждые 300 с только сбивает, а число показывается честное.
    $retryAuto = $retryAfter !== null && $retryAfter <= 300;
    $retryAnim = $retryAfter === null ? null : min($retryAfter, 300);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if ($retryAuto)
        <meta http-equiv="refresh" content="{{ $retryAfter }}">
    @endif
    <title>{{ $code }} — {{ $appName }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" sizes="any">
    <link rel="stylesheet" href="/css/errors.css">
</head>
<body data-error="{{ $code }}">
<div class="bg-grid"></div>
<div class="scanlines"></div>
<div class="petals"><i></i><i></i><i></i><i></i><i></i></div>

<div class="page">
    <header class="topbar">
        <div class="brand">
            <svg viewBox="0 0 64 64" aria-hidden="true">
                <rect width="64" height="64" rx="14" fill="#18181b"/>
                <rect x="14" y="14" width="15" height="15" rx="4" fill="#fafafa"/>
                <rect x="14" y="35" width="15" height="15" rx="4" fill="#fafafa"/>
                <rect x="35" y="35" width="15" height="15" rx="4" fill="#fafafa"/>
                <rect x="35" y="14" width="15" height="15" rx="4" fill="#f97316"/>
            </svg>
            <span>{{ $appName }}</span>
        </div>
        <div class="top-meta">error_page / <b>{{ $code }}</b></div>
    </header>

    <main class="stage">
        <section class="copy">
            <div class="ghost-code" aria-hidden="true">{{ $code }}</div>
            <p class="eyebrow">{{ $eyebrow }}</p>
            <h1>{!! $title !!}</h1>
            <p class="lead">{{ $lead }}</p>

            @if ($retryAfter)
                <div class="retry-block">
                    <p class="retry">{{ $retryAfter }}<span>{{ __('errors.retry_unit') }}</span></p>
                    <span class="retry-bar" style="--t: {{ $retryAnim }}s" aria-hidden="true"><i></i></span>
                    <p class="retry-note">{{ $retryAuto ? __('errors.retry_note') : __('errors.retry_note_manual') }}</p>
                </div>
            @endif

            <div class="actions">
                <a class="btn primary" href="{{ $primaryHref }}">
                    @if (($icon ?? null) === 'retry' || in_array($code, [500, 503, 419, 429, 502, 504], true))
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5"/>
                        </svg>
                    @elseif (($icon ?? null) === 'home' || in_array($code, [404, 405, 413, 400, 401, 403], true))
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="m3 11 9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>
                        </svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>
                        </svg>
                    @endif
                    <span>{{ $primary }}</span>
                </a>

                <a class="btn ghost" href="{{ $secondaryHref }}" rel="nofollow">
                    @if ($code === 404)
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M19 12H5m7-7-7 7 7 7"/>
                        </svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="m3 11 9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>
                        </svg>
                    @endif
                    <span>{{ $secondary }}</span>
                </a>
            </div>

            <p class="hint">{!! $hint !!}</p>
        </section>

        <section class="art" aria-label="{{ __('errors.mascot') }}">
            <div class="bg" aria-hidden="true">
                <span class="halo"></span>
                <span class="ring"></span>
                <span class="rain">
                    @for ($i = 0; $i < 6; $i++)
                        <b>{{ $digits[$i % count($digits)] }}</b>
                    @endfor
                </span>
                <span class="props">
                    <i class="zz z1">z</i><i class="zz z2">Z</i><i class="zz z3">z</i>
                    <i class="smoke k1"></i><i class="smoke k2"></i><i class="smoke k3"></i>
                    <i class="spark p1"></i><i class="spark p2"></i><i class="spark p3"></i><i class="spark p4"></i>
                    <i class="dash h1"></i><i class="dash h2"></i>
                </span>
            </div>

            <div class="character">
                <img src="/images/errors/{{ $mascot }}.png" alt="{{ $alt }}">
                <div class="bubble">{{ $bubble }}</div>
                <div class="sticker">{!! $sticker !!}</div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <span>© {{ date('Y') }} {{ $appName }} · error_page</span>
        <span>status {{ $code }}</span>
    </footer>
</div>
</body>
</html>
