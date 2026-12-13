<?php

// Явные соединения (`long`/`images`/`analytics`) повторяют режим по умолчанию:
// если приложение работает на `sync` (тесты, e2e), джобы должны выполняться
// сразу, иначе они уйдут в Redis без воркера и «зависнут».
$explicitDriver = env('QUEUE_CONNECTION', 'database') === 'sync' ? 'sync' : 'redis';

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis",
    |          "deferred", "background", "failover", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            // G4 ревью 2026-12-12: длинные задачи (видео, тяжёлые операции с
            // тегами) переехали на соединение `long` со своим `retry_after`.
            // Здесь — только короткие задачи: 90 с, чтобы упавший воркер
            // повторял их через полторы минуты, а не через 31.
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
            // B2 ревью 2026-12-12: джобы (включая broadcast-события) не уходят
            // до коммита транзакции и не отправляются по откаченной.
            'after_commit' => true,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            // Соединение проектом не используется, но инвариант общий с database.
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            'block_for' => 0,
            // B2 ревью 2026-12-12: соединение проектом не используется, но
            // инвариант общий — после коммита.
            'after_commit' => true,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            // B2 ревью 2026-12-12: после коммита (соединение не используется).
            'after_commit' => true,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            // G4 ревью 2026-12-12: короткие очереди (default/notifications) —
            // 150 с (больше таймаута их супервизоров — 120 с); images и
            // analytics живут на своих соединениях, длинные — на `long`.
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 150),
            'block_for' => null,
            // B2 ревью 2026-12-12: см. `database` — стенд работает на Redis.
            'after_commit' => true,
        ],

        /*
         * Длинные очереди: видео-транскод и тяжёлые операции с тегами.
         * `retry_after` обязан быть больше таймаута джобы, иначе Redis вернёт
         * задачу в очередь, пока она ещё выполняется (дубли и гонки).
         */
        'long' => [
            'driver' => $explicitDriver,
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('LONG_QUEUE', 'video'),
            'retry_after' => (int) env('LONG_QUEUE_RETRY_AFTER', 1860),
            'block_for' => null,
            'after_commit' => true,
        ],

        /*
         * Картинки: Imagick-обработка, таймаут супервизора 600 с.
         */
        'images' => [
            'driver' => $explicitDriver,
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'images',
            'retry_after' => (int) env('IMAGES_QUEUE_RETRY_AFTER', 660),
            'block_for' => null,
            'after_commit' => true,
        ],

        /*
         * Аналитика: батч-вставки и ночная агрегация, таймаут 300 с.
         */
        'analytics' => [
            'driver' => $explicitDriver,
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => 'analytics',
            'retry_after' => (int) env('ANALYTICS_QUEUE_RETRY_AFTER', 360),
            'block_for' => null,
            'after_commit' => true,
        ],

        'deferred' => [
            'driver' => 'deferred',
        ],

        'background' => [
            'driver' => 'background',
        ],

        'failover' => [
            'driver' => 'failover',
            'connections' => [
                'database',
                'deferred',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'sqlite'),
        'table' => 'failed_jobs',
    ],

];
