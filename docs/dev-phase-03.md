# Фаза 3 — Обработка изображений и медиа

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 3). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 3. Обработка изображений и медиа

> **Стек обработки медиа зафиксирован в 1.4.** Для изображений и анимаций — `intervention/image` (драйвер `Imagick`), для видео — `pbmedia/laravel-ffmpeg`, для MIME — `ext-fileinfo` + magic bytes. Никаких «своих» реализаций.
>
> `ImageService` использует `ImageManager` (Intervention Image) и фасад `Image` (Laravel 13) для изображений/анимаций и `FFMpeg` (Laravel FFMpeg) для видео.

#### 3.1. Сервисы обработки ✅ (2026-11-14)

> **Границы Media Library ↔ `post_files` зафиксированы в [ADR-0019](adr/0019-media-library-boundary.md):**
> коллекции (`original`, `preview`, `sample`, `frames`) — на `Post`; превью 200×200 и сэмпл 1500×1500 —
> **конверсии пакета** (Imagick); кадры анимаций — `ImageService::extractFrames()`, видео-артефакты —
> `VideoService`; путь артефакта пишется **только** в `post_files.path`; структура
> `media/originals/{YYYY}/{MM}/{md5}.{ext}` — кастомный `App\Services\Media\MediaPathGenerator`.
> Поэтому `ImageService::generatePreview()`/`generateSample()` в этой фазе **не реализуются**.
- [x] `app/Services/ImageProcessing/ImageService.php` (Fat Service) — `process(UploadedFile): ImageData` (MD5, CRC32, MIME, размеры, признак анимации), `extractFrames()` (WebP-кадры; `sliceAnimation` мутирует изображение — каждый кадр из свежего декода), `generateAnimatedSample()` (сжатый анимированный WebP — уточнение к ADR-0019, конверсии пакета дают статичный кадр). `generatePreview()`/`generateSample()` — **делает Media Library** (конверсии на `Post`)
- [x] `app/Services/ImageProcessing/VideoService.php` — `process(): VideoData` (длительность/разрешение/битрейт через FFProbe), `generateThumbnail()` (кадр-обложка `ImageFormat`), `transcodeToWebm()` (VP9, CRF 32, 720p, без звука — `Formats\WebmVp9Format`)
- [x] `app/Services/ImageProcessing/Formats/` — `WebmVp9Format`; отдельные стратегии по MIME не нужны: изображения обрабатывает Media Library (ADR-0019), формат транскода зафиксирован
- [x] `ImageFileRule`, `VideoFileRule` — расширение из `config/media.php` + MIME по magic bytes; для изображений — реальное декодирование Imagick, глубокая проверка видео — в `VideoService::process()` внутри job
- [x] **Fat Service** — без `Request`, возвращают DTO `App\DTO\ImageData` / `VideoData`
- [x] `Post implements HasMedia` + `InteractsWithMedia`: коллекции `original` (singleFile) и `frames`, конверсии `preview` (200×200 WebP) и `sample` (1500×1500 WebP) с `nonQueued()`; `config/media-library.php` → диск `media` + `MediaPathGenerator`

**Тесты блока 3.1:** `tests/Feature/Media/{ImageServiceTest,MediaPathTest,VideoFormatTest}.php` — 6 passed (реальные конверсии Imagick, кадры GIF, пути `originals/frames/previews`).

#### 3.2. Очередь ✅ (2026-11-14)
- [x] Job `ProcessUploadedPostJob` (очередь `images`) — ImageService → оригинал в Media Library (+ конверсии preview/sample) → `post_files` → поля `posts` → кадры анимации в `post_frames`/коллекцию `frames`; теги (`tags_array`/`tags_string`) берутся из payload (прямая запись, `UpdatePostTagsAction` — Фаза 6)
  - [x] Атрибуты Laravel 13: `#[Tries(3)]`, `#[MaxExceptions(3)]`, `#[Backoff([10, 30, 60])]` (у видео — `[30, 60, 120]`)
- [x] Job `ProcessUploadedVideoJob` (очередь `video`) — VideoService → `post_files` (original, preview-кадр, WebM-sample) → поля `posts`; кадр-обложка для коротких видео берётся с `duration/2` (иначе `getFrameFromSeconds(1)` не находил кадр)
- [x] Job `RegeneratePreviewsJob` — копирует оригинал во временный файл, очищает коллекции и `post_files`, перезапускает обработку
- [x] Retry: 3 попытки, exponential backoff (backoff-атрибуты выше)
- [x] Failed job → уведомление админу (`App\Notifications\JobFailedNotification`), `job_tasks.status = failed` (`App\Services\Media\JobFailureReporter`)

**Тесты блока 3.2:** `tests/Feature/Media/{ProcessUploadedJobTest,JobFailureReporterTest}.php` — 5 passed (изображение → артефакты, кадры GIF, видео с WebM, репортер ошибок).

#### 3.3. Хранение ✅ (2026-11-14)
- [x] Диск `media` — `storage/app/media` (`config/filesystems.php`), каталоги `originals/`, `previews/`, `samples/`, `frames/`, `responsive/` (струкрура — `MediaPathGenerator`, ADR-0019)
- [x] Структура: `originals/{YYYY}/{MM}/{md5}.{ext}` (+ `previews/{md5}/{md5}-preview.webp`, `samples/{md5}/{md5}-sample.webm`, `frames/{md5}/{index}.webp`)
- [x] **Dedup по MD5** — через уникальный `posts.md5` (один файл = один пост); попытка дубликата отклоняется `CreatePostAction` (`DuplicatePostException`, Фаза 6), отдельная ветка в job не нужна (ADR-0019, уточнение)
- [x] Endpoint `GET /media/{path}` — `App\Http\Controllers\MediaController`: `public`/`unlisted` — доступны всем (в т.ч. гостям, ADR-0013), `private` — только автор и стафф, остальным 404 (ADR-0020); кэш-заголовки `immutable` для публичных файлов
- [x] `App\Contracts\MediaStorage` + `LocalMediaStorage` (реализация, биндинг в `AppServiceProvider`) + `S3MediaStorage` (заготовка, `absolutePath()` запрещён)

**Тесты блока 3.3:** `tests/Feature/Media/MediaEndpointTest.php` — 6 passed (контракт, public/unlisted/private, 404 для отсутствующего файла).

#### 3.4. Inertia-интеграция
- [ ] `pages/posts/Create.svelte` — drag&drop (`svelte-dnd-action` или HTML5), превью для изображений и видео
- [ ] `components/posts/UploadZone.svelte`
- [ ] Прогресс загрузки через `useForm`
- [ ] После upload — редирект, real-time обновление (см. Фаза 5)

**Приёмка фазы 3:** JPG/PNG/GIF/WebP/AVIF/HEIC загружаются, превью/сэмпл генерируются, dedup работает, `/media/` раздаёт файлы, `tags_array` заполняется. WebM/MP4 загружаются, thumbnail и WebM-транскод генерируются в очереди.

---
