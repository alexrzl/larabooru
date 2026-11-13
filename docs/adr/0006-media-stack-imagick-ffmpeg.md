# ADR-0006. Медиа-стек: intervention/image (Imagick) + pbmedia/laravel-ffmpeg

- **Статус:** принято
- **Дата:** 2026-11-13
- **Пункты Фазы 0:** «Зафиксировать медиа-стек (раздел 1.4): выбрать драйвер, подтвердить поддержку видео»
- **Источник:** `TZ_DEVELOPER.md` 1.1, 1.4.1–1.4.6, Фаза 3; `TZ_AI.md` Фаза 1.2, 0.5
- **Связанные:** ADR-0007 (Media Library), ADR-0008 (видео), ADR-0005 (хранение), ADR-0014 (лимиты)

## Контекст

Имиджборд обрабатывает статичные изображения (JPG, PNG, WebP, AVIF, HEIC), анимации (GIF, анимированный WebP) и видео (WebM, MP4). Требуется выбрать: драйвер изображений (Imagick / libvips / GD), набор Composer- и системных зависимостей, поведение по анимациям и метаданным, место тяжёлой обработки.

## Решение

1. **Изображения и анимации:** `intervention/image:^4.0` + `intervention/image-laravel:^1.0`, **драйвер `Imagick`** (`\Intervention\Image\Drivers\Imagick\Driver`). GD не используется.
2. **Опции драйвера** (`config/intervention-image.php`): `autoOrientation: true` (поворот по EXIF), `decodeAnimation: true` (анимации читаются как анимации), `strip: false` (метаданные оригиналов сохраняются), `backgroundColor: 'ffffff'`.
3. **Видео:** `pbmedia/laravel-ffmpeg:^8.0` + системные `ffmpeg`/`ffprobe`; пути — `FFMPEG_PATH`, `FFPROBE_PATH`. Детали — ADR-0008.
4. **Системные зависимости (Docker-образ и хост, 1.4.1):** PHP 8.3+, `ext-imagick`, `ext-exif`, `ext-fileinfo`, `ext-mbstring`, бинарники ImageMagick (нужны для AVIF/HEIC, CMYK, ICC), FFmpeg + ffprobe. Opt-in: `libvips`, `exiftool`.
5. **`libvips` — не драйвер:** остаётся опциональной системной зависимостью «на будущее»; переключение драйвера возможно только новым ADR. В образ можно не ставить.
6. **Производные артефакты (1.4.3):**
   - статика: `preview` 200×200 (WebP), `sample` 1500×1500, оригинал;
   - анимации: `preview` — первый кадр, `sample` — сжатая анимация, кадры → `post_frames` (`sliceAnimation`);
   - видео: `preview` — кадр-обложка, `sample` — WebM-транскод (ADR-0008).
7. **Тяжёлая обработка — только в очереди** (`ProcessUploadedPostJob` — очередь `images`, `ProcessUploadedVideoJob` — `video`), никогда синхронно в HTTP-запросе (1.4.5, Фаза 3.2).
8. **MIME определяется по содержимому** — `finfo_file` + magic bytes (+ проверка реальной природы через Imagick/ffprobe), не по расширению (1.4.3, Фаза 9.5).
9. **Запрещено (1.4.5):** своя реализация обработки, `exec('convert ...')`, GD-драйвер по умолчанию, удаление метаданных оригиналов, синхронная обработка видео.
10. **Границы AI:** AI создаёт только заготовки `ImageService`/`VideoService` с `// TODO` и псевдокод в терминах Intervention Image / Laravel FFMpeg (`TZ_AI.md` 0.5), не реализует обработку и не правит `Dockerfile` под медиа.

## Последствия

- Чек-лист 1.4.6 (Фаза 1) становится обязательным шлюзом перед Фазой 3: `php -m` (imagick/exif/fileinfo/mbstring), `identify -list format` (AVIF/HEIC), `ffmpeg -version`, тестовые файлы JPG/PNG/GIF/WebP/AVIF/HEIC через `Image::decodePath(...)`, WebM/MP4 через `FFMpeg::fromDisk(...)`.
- **API Intervention Image v4** (проверено на 4.4.1): чтение — `decode()` / `decodePath()` / `decodeBinary()`, запись — `encode()` / `encodeUsingFormat(Format::WEBP)` / `encodeUsingPath()`. Устаревшие v3-вызовы `fromPath()`, `make()`, `toWebp()` **не существуют** и дают `Error: Call to undefined method`. Драйвер передаётся как FQCN класса (строка `'imagick'` не принимается).
- Imagick тяжелее GD по памяти: обработка в очереди + лимиты воркеров Horizon (Фаза 10) обязательны.
- `ext-imagick` ≥ 3.7 и свежий ImageMagick обязательны на dev/staging/prod — это требование к хостингу (ADR-0015).
- Анимации и видео дают больше артефактов на пост → рост диска (ADR-0005) и времени обработки.

## Альтернативы

| Альтернатива | Почему отклонена |
|--------------|------------------|
| GD | Не читает анимации «из коробки», нет CMYK/ICC, медленнее на больших файлах (1.4.5). |
| libvips как рабочий драйвер | Быстрее, но требует установки `vips` и PHP-расширения; выгода не оправдана на старте. |
| `pawlox/video-thumbnail`, `lychee-org/php-exif` | Опциональны (1.4.2): подключаются, если понадобится расширенный EXIF/IPTC/XMP. |
| Свои вызовы `imagick`/`ffmpeg` из PHP | Противоречит 1.4.5 и лишает кросс-платформенности. |
