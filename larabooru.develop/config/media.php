<?php

/*
|--------------------------------------------------------------------------
| Медиа: лимиты и допустимые форматы
|--------------------------------------------------------------------------
|
| Источник: TZ_DEVELOPER.md 1.4.4 (переменные .env) и ADR-0014 (лимиты загрузки).
|
| Правила (ADR-0014):
|   - лимиты одинаковы для всех авторизованных ролей (user / moderator / admin);
|   - гость не загружает ничего (ADR-0013: гость только читает);
|   - одна единица контента на пост; множественная загрузка — вне первой версии;
|   - значения не хардкодятся в коде: только этот конфиг и .env.
|
| Где проверяется:
|   - размер и расширение — FormRequest (AI-Фаза 5, StorePostRequest);
|   - реальная природа файла (MIME по содержимому, Imagick/ffprobe) —
|     ImageFileRule / VideoFileRule (TZ_DEVELOPER.md 3.1, зона разработчика);
|   - частота загрузок (rate limiting) — TZ_DEVELOPER.md 9.2, Фаза 9.
|
*/

return [

    // Диск хранения (ADR-0005): storage/app/media
    'disk' => env('MEDIA_DISK', 'media'),

    'limits' => [

        // Человекочитаемые значения (1.4.4) — для сообщений об ошибках и .env.example.
        // Перевод в байты делает правило валидации (Фаза 3/5), чтобы не дублировать числа.
        'image_size' => env('MEDIA_MAX_IMAGE_SIZE', '50M'),
        'video_size' => env('MEDIA_MAX_VIDEO_SIZE', '500M'),

        // Числовые лимиты в килобайтах: правило Laravel `max:` для файлов работает в КБ.
        'image_max_kb' => (int) env('MEDIA_MAX_IMAGE_KB', 50 * 1024),
        'video_max_kb' => (int) env('MEDIA_MAX_VIDEO_KB', 500 * 1024),

        // Гость (неавторизованный) загружать не может.
        'guest_can_upload' => false,

        // Первая версия: один файл на пост (posts.md5 / file_ext / width / height / file_size).
        'per_post_files' => 1,

        // С16 пост-ревью 2026-11-23: потолок стороны изображения. Должен совпадать
        // с ресурсным лимитом `width`/`height` в `docker/php/imagemagick-policy.xml`
        // (16KP): иначе валидация пропустит файл, который Imagick всё равно отвергнет
        // уже в очереди.
        'image_max_dimension' => (int) env('MEDIA_MAX_DIMENSION', 16384),

    ],

    // Кадры анимации (С17 пост-ревью): сколько кадров максимум вырезаем в `post_frames`.
    'frames' => [
        'max' => (int) env('MEDIA_MAX_FRAMES', 60),
    ],

    // Аватар (волна 17): квадратный кроп по центру → WebP.
    // `size` — сторона квадрата; аватар приводится к ней и не зависит от
    // исходного соотношения сторон (апскейл разрешён). `max_dimension` —
    // потолок стороны исходника в валидации: 2 МБ сжатого PNG может
    // декодироваться в десятки мегапикселей, а кроп обрабатывается синхронно.
    // Клампы в `AvatarService`: сторона 32..1024, качество 10..100.
    'avatar' => [
        'size' => (int) env('AVATAR_SIZE', 256),
        'quality' => (int) env('AVATAR_QUALITY', 85),
        'max_dimension' => (int) env('AVATAR_MAX_DIMENSION', 8192),
    ],

    // Видео (С18 пост-ревью): лимиты проверяются ffprobe ДО транскода — и в
    // валидации (422), и в очереди (падение задачи с понятным сообщением).
    // 900 с и 4096 px согласованы с владельцем 2026-11-25 (решение по батчу 5.2).
    'video' => [
        'max_duration' => (int) env('MEDIA_MAX_VIDEO_DURATION', 900),
        'max_dimension' => (int) env('MEDIA_MAX_VIDEO_DIMENSION', 4096),
    ],

    // Расширение по определённому MIME (С23 пост-ревью): имя файла от клиента —
    // не источник истины. Используется `App\Support\Media\MediaType`.
    'mime_extensions' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/heic' => 'heic',
        'image/heif' => 'heic',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ],

    // Временные файлы загрузки (`tmp/`): если job упал или был прерван, файл
    // остаётся на диске. Через `/media/{path}` он больше не отдаётся (нужен
    // владелец — Д1), но место занимает; чистит `media:prune-temporary`.
    'temporary' => [
        'directory' => 'tmp',
        'ttl_hours' => (int) env('MEDIA_TMP_TTL_HOURS', 24),
    ],

    // Осиротевшие файлы (волна 14, ADR-0019): файл на диске, на который нет
    // строки в `post_files`/`post_frames`/`user_profiles.avatar_path`.
    // Чистит `media:prune-orphans`: по умолчанию только отчёт, перенос в
    // `quarantine/{Y-m-d}/…` и удаление наборов старше TTL — с `--delete`.
    // `tmp/` в список не входит — у него своя команда (`media:prune-temporary`).
    'orphans' => [
        'directories' => ['originals', 'previews', 'samples', 'frames', 'avatars'],
        'quarantine_directory' => 'quarantine',
        'quarantine_ttl_days' => (int) env('MEDIA_QUARANTINE_TTL_DAYS', 7),
        'min_age_hours' => (int) env('MEDIA_ORPHANS_MIN_AGE_HOURS', 24),
    ],

    'allowed' => [

        'image_extensions' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('MEDIA_ALLOWED_IMAGE_EXTENSIONS', 'jpg,jpeg,png,gif,webp,avif,heic')),
        ))),

        'video_extensions' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('MEDIA_ALLOWED_VIDEO_EXTENSIONS', 'webm,mp4')),
        ))),

    ],

];
