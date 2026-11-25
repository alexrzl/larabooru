<?php

/**
 * Допустимые значения cookie внешнего вида (Н10 пост-ревью 2026-11-23).
 *
 * `appearance` и `color_scheme` пишутся из JS, а читаются в `app.blade.php`
 * как атрибуты `<html>` (`data-theme`, `class="dark"`). Без allowlist строка
 * из cookie попадала в разметку без проверки — подделанная cookie ломала
 * вёрстку (и давала отражение произвольного текста в атрибут).
 *
 * Значения обязаны совпадать с `resources/js/types/ui.ts` (ADR-0022).
 */
return [

    'appearances' => ['light', 'dark', 'system'],

    'default_appearance' => 'system',

    'color_schemes' => [
        'default',
        'nord',
        'dracula',
        'solarized',
        'gruvbox',
        'catppuccin',
        'tokyo-night',
        'rose-pine',
    ],

    'default_color_scheme' => 'default',

];
