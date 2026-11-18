<?php

use Illuminate\Support\Facades\File;

/**
 * Регрессия к багу 2026-11-18: в спред-пропах снипетов (`asChild`) события
 * обязаны называться в нижнем регистре.
 *
 * Svelte 5 обрабатывает спред как `event_name = key.slice(2)`, поэтому
 * `onClick` регистрирует слушатель на несуществующем событии `Click` —
 * кнопка/пункт меню молча ничего не делают (так не открывался Modal).
 * Компонентные callback-пропы (`onFile`, `onPrev` в `$props()`) сюда не
 * попадают: проверяются только вызовы `{@render children?.(…)}`.
 */
test('snippet spread props use lowercase dom event names', function () {
    $offenders = [];

    foreach (File::allFiles(resource_path('js/components')) as $file) {
        if ($file->getExtension() !== 'svelte') {
            continue;
        }

        $contents = $file->getContents();

        if (preg_match_all('/@render children\?\.\(\{[^}]*\bon[A-Z][a-zA-Z]*:/', $contents, $matches) > 0) {
            $offenders[] = $file->getRelativePathname().': '.implode(', ', $matches[0]);
        }
    }

    expect($offenders)->toBe([]);
});
