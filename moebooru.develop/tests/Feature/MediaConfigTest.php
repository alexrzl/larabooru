<?php

/**
 * ADR-0014: лимиты загрузки одинаковы для всех авторизованных ролей,
 * гость не загружает, значения берутся из конфига (config/media.php + .env).
 */
test('media limits follow ADR-0014', function () {
    expect(config('media.limits.image_size'))->toBe('50M')
        ->and(config('media.limits.video_size'))->toBe('500M')
        ->and(config('media.limits.guest_can_upload'))->toBeFalse()
        ->and(config('media.limits.per_post_files'))->toBe(1);
});

test('media disk and allowed extensions are configured', function () {
    $normalize = fn (string $path): string => str_replace('\\', '/', $path);

    expect(config('media.disk'))->toBe('media')
        ->and($normalize((string) config('filesystems.disks.media.root')))
        ->toBe($normalize(storage_path('app/media')))
        ->and(config('media.allowed.image_extensions'))
        ->toBe(['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic'])
        ->and(config('media.allowed.video_extensions'))
        ->toBe(['webm', 'mp4']);
});

test('media library ceiling does not cut files earlier than project limits', function () {
    expect(config('media-library.max_file_size'))->toBeGreaterThanOrEqual(500 * 1024 * 1024);
});

/**
 * С20 пост-ревью 2026-11-23: S3-диск пока не подключён, но заготовка не должна
 * давать публичных ссылок в обход `/media/{path}`. Проверяем, что объекты
 * приватные и публичный `url` не задан (выдача — подписанной ссылкой).
 */
test('s3 media disk is private and has no public url', function () {
    expect(config('filesystems.disks.s3.visibility'))->toBe('private')
        ->and(config('filesystems.disks.s3.url'))->toBeNull();
});
