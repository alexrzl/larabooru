<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $colorScheme ?? 'default' }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Фавикон — только SVG (согласовано 2026-11-26, концепция G). --}}
        <link rel="icon" href="/favicon.svg" type="image/svg+xml" sizes="any">

        @fonts

        {{-- Reverb: runtime-конфиг вместо запечённых VITE_* (D9 ревью 2026-11-28).
             Мета-тег, а не inline-скрипт: CSP `script-src 'self'` в prod
             блокирует встроенные скрипты. --}}
        <meta name="reverb-config" content="{{ json_encode(\App\Support\Realtime\ReverbClient::payload()) }}">

        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
