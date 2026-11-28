<?php

namespace App\Support\Media;

use App\Models\AppSetting;
use App\Models\Post;

/**
 * Настройки обработки медиа из админки (`/settings`, раздел «Медиа»).
 *
 * Значения хранятся в `app_settings` строками; здесь — типизированные геттеры
 * с безопасными значениями по умолчанию и валидацией диапазонов.
 */
final class MediaSettings
{
    public const DEFAULT_PREVIEW_SIZE = 400;

    public const DEFAULT_FULL_QUALITY = 90;

    /** Форматы-источники, для которых генерируется «увеличенная версия». */
    public const IMAGE_FORMATS = ['png', 'jpg', 'jpeg', 'webp', 'gif'];

    public const VIDEO_FORMATS = ['webm', 'mp4', 'mov', 'mkv'];

    public static function previewSize(): int
    {
        $value = (int) AppSetting::get('media_preview_size', (string) self::DEFAULT_PREVIEW_SIZE);

        return max(100, min(800, $value > 0 ? $value : self::DEFAULT_PREVIEW_SIZE));
    }

    /** Превью квадратное (обрезка) или с сохранением пропорций. */
    public static function previewSquare(): bool
    {
        return AppSetting::bool('media_preview_square', false);
    }

    /** Качество JPG «увеличенной версии» (40–100). */
    public static function fullQuality(): int
    {
        $value = (int) AppSetting::get('media_full_quality', (string) self::DEFAULT_FULL_QUALITY);

        return max(40, min(100, $value > 0 ? $value : self::DEFAULT_FULL_QUALITY));
    }

    /**
     * Форматы-источники, для которых делаем увеличенную версию.
     *
     * @return list<string>
     */
    public static function fullFormats(): array
    {
        return self::csv('media_full_formats', ['png'], self::IMAGE_FORMATS);
    }

    /**
     * Разрешённые видео-форматы (загрузка и обработка).
     *
     * @return list<string>
     */
    public static function videoFormats(): array
    {
        $configured = array_values(array_filter(
            array_map(static fn (mixed $ext): string => strtolower((string) $ext), (array) config('media.allowed.video_extensions', [])),
            static fn (string $ext): bool => $ext !== '',
        ));

        return self::csv('media_video_formats', $configured !== [] ? $configured : ['webm', 'mp4'], self::VIDEO_FORMATS);
    }

    public static function keepOriginalImages(): bool
    {
        return AppSetting::bool('media_keep_original_images', true);
    }

    public static function keepOriginalVideos(): bool
    {
        return AppSetting::bool('media_keep_original_videos', true);
    }

    /**
     * @param  list<string>  $default
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private static function csv(string $key, array $default, array $allowed): array
    {
        $raw = AppSetting::get($key);

        if ($raw === null || trim($raw) === '') {
            return $default;
        }

        $values = array_values(array_filter(
            array_map(static fn (string $value): string => strtolower(trim($value)), explode(',', $raw)),
            static fn (string $value): bool => in_array($value, $allowed, true),
        ));

        return $values === [] ? $default : $values;
    }
}
