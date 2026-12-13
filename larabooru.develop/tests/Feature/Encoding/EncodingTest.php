<?php

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * G8 ревью 2026-12-12: комментарии не должны содержать «мохито» —
 * UTF-8, прочитанный как CP1251 (например, `РЈРґР°Р»РµРЅРёРµ` вместо `Удаление`).
 *
 * Признак: строка валидна как UTF-8, но после перекодирования в CP1251 её байты
 * снова складываются в валидный UTF-8 с кириллицей — значит, это дважды
 * закодированный русский текст. Обычная кириллица при таком преобразовании
 * даёт невалидный UTF-8 и не срабатывает.
 */
function isMojibakeLine(string $line): bool
{
    if (! preg_match('/[\x{0400}-\x{04FF}]/u', $line)) {
        return false;
    }

    $cp1251 = @iconv('UTF-8', 'CP1251//IGNORE', $line);

    if ($cp1251 === false || $cp1251 === '' || ! mb_check_encoding($cp1251, 'UTF-8')) {
        return false;
    }

    return (bool) preg_match('/[\x{0400}-\x{04FF}]/u', $cp1251);
}

test('исходники не содержат UTF-8, прочитанного как CP1251', function () {
    $roots = [
        base_path('app'),
        base_path('tests/e2e'),
        resource_path('js'),
        base_path('database'),
        base_path('config'),
        base_path('routes'),
    ];

    $offenders = [];

    foreach ($roots as $root) {
        if (! File::isDirectory($root)) {
            continue;
        }

        /** @var SplFileInfo $file */
        foreach (File::allFiles($root) as $file) {
            if (! in_array($file->getExtension(), ['php', 'ts', 'js', 'svelte'], true)) {
                continue;
            }

            foreach (explode("\n", $file->getContents()) as $index => $line) {
                if (isMojibakeLine($line)) {
                    $offenders[] = $file->getRelativePathname().':'.($index + 1);
                }
            }
        }
    }

    expect($offenders)->toBe([], 'Найдено «мохито» (UTF-8 → CP1251): '.implode(', ', $offenders));
});
