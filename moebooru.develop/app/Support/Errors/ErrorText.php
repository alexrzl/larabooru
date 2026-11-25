<?php

namespace App\Support\Errors;

/**
 * Маскировка абсолютных путей в текстах ошибок (С22 пост-ревью 2026-11-23).
 *
 * Текст исключения из упавшей задачи пишется в `job_tasks.error_message`,
 * уходит в broadcast `JobFailed` и в уведомление администраторам. Туда попадают
 * абсолютные пути сервера (`/var/www/html/storage/app/media/...`, `D:\...`),
 * которые раскрывают раскладку диска. Для диагностики достаточно имени файла,
 * поэтому каталоги заменяются на `…/`.
 */
final class ErrorText
{
    public const FALLBACK = 'Неизвестная ошибка';

    public static function sanitize(?string $message, int $limit = 2000): string
    {
        $text = $message ?? self::FALLBACK;

        // Windows: `D:\work\storage\a.jpg` → `…/a.jpg`.
        $text = (string) preg_replace_callback(
            '#(?<!\w)[A-Za-z]:\\\\[^:*?"<>|\r\n]+#',
            static fn (array $match): string => '…/'.basename(str_replace('\\', '/', $match[0])),
            $text,
        );

        // Unix: `/var/www/html/…/a.webp` → `…/a.webp`.
        // `(?<![\w:/])` не задевает пути внутри URL (`https://host/a/b`).
        $text = (string) preg_replace(
            '#(?<![\w:/])/(?:[^/\s:*?"<>|]+/)+([^/\s:*?"<>|]+)#',
            '…/$1',
            $text,
        );

        return mb_substr($text, 0, $limit);
    }
}
