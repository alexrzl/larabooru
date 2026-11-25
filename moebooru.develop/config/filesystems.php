<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // Медиа имиджборда: originals / previews / samples / frames (ADR-0005, TZ_DEVELOPER.md 1.4, 3.3).
        // Раздача — через эндпоинт GET /media/{path}, а не напрямую из public/.
        //
        // `permissions` обязательны: файлы пишет Horizon (root, umask 077), а отдаёт
        // php-fpm под www-data — без них каталоги 0700/файлы 0600 давали 404 на
        // `/media/*` (Dev-Фаза 11, тот же дефект, что в «хвостах» PROGRESS).
        'media' => [
            'driver' => 'local',
            'root' => storage_path('app/media'),
            'visibility' => 'private',
            'permissions' => ['file' => 0o644, 'dir' => 0o755],
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // С20 пост-ревью 2026-11-23: заготовка S3 (ADR-0005), сейчас не забинжена.
        // Объекты приватные, а `url` НЕ задаём: публичная ссылка на бакет обошла бы
        // проверку доступа `/media/{path}` (MediaController). Для выдачи —
        // `S3MediaStorage::url()` с подписанной временной ссылкой.
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'visibility' => 'private',
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
