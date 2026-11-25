<?php

return [
    'ffmpeg' => [
        // Пути к бинарникам — из .env (TZ_DEVELOPER.md 1.4.4): FFMPEG_PATH / FFPROBE_PATH.
        'binaries' => env('FFMPEG_PATH', '/usr/bin/ffmpeg'),

        'threads' => 12,   // set to false to disable the default 'threads' filter
    ],

    'ffprobe' => [
        'binaries' => env('FFPROBE_PATH', '/usr/bin/ffprobe'),
    ],

    // С18/С32 пост-ревью: транскод не должен жить дольше job и horizon-таймаута
    // (`supervisor-video` = 1800), иначе Redis вернёт задачу в очередь (retry_after)
    // и получится дубль обработки.
    'timeout' => (int) env('FFMPEG_TIMEOUT', 1800),

    'log_channel' => env('LOG_CHANNEL', 'stack'),   // set to false to completely disable logging

    'temporary_files_root' => env('FFMPEG_TEMPORARY_FILES_ROOT', sys_get_temp_dir()),

    'temporary_files_encrypted_hls' => env('FFMPEG_TEMPORARY_ENCRYPTED_HLS', env('FFMPEG_TEMPORARY_FILES_ROOT', sys_get_temp_dir())),
];
