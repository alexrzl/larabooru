# Фаза 3 — Обработка изображений и медиа

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 3). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 3. Обработка изображений и медиа

> **Стек обработки медиа зафиксирован в 1.4.** Для изображений и анимаций — `intervention/image` (драйвер `Imagick`), для видео — `pbmedia/laravel-ffmpeg`, для MIME — `ext-fileinfo` + magic bytes. Никаких «своих» реализаций.
>
> `ImageService` использует `ImageManager` (Intervention Image) и фасад `Image` (Laravel 13) для изображений/анимаций и `FFMpeg` (Laravel FFMpeg) для видео.

#### 3.1. Сервисы обработки

> **Границы Media Library ↔ `post_files` зафиксированы в [ADR-0019](adr/0019-media-library-boundary.md):**
> коллекции (`original`, `preview`, `sample`, `frames`) — на `Post`; превью 200×200 и сэмпл 1500×1500 —
> **конверсии пакета** (Imagick); кадры анимаций — `ImageService::extractFrames()`, видео-артефакты —
> `VideoService`; путь артефакта пишется **только** в `post_files.path`; структура
> `media/originals/{YYYY}/{MM}/{md5}.{ext}` — кастомный `App\Services\Media\MediaPathGenerator`.
> Поэтому `ImageService::generatePreview()`/`generateSample()` в этой фазе **не реализуются**.
- [ ] `app/Services/ImageProcessing/ImageService.php` (Fat Service, раздел 1.3):
  - `process(UploadedFile): ImageData` — размеры, MD5, CRC32, MIME
  - `generatePreview(string $path): string` — превью 200×200 (WebP)
  - `generateSample(string $path): string` — сэмпл 1500×1500
  - `extractFrames(string $path): array` — для GIF/WebP (`sliceAnimation`)
- [ ] `app/Services/ImageProcessing/VideoService.php`:
  - `process(UploadedFile): VideoData` — длительность, разрешение, битрейт (через `FFMpeg::fromDisk()->getFFProbe()`)
  - `generateThumbnail(string $path): string` — кадр-обложка (`getFrameFromSeconds(1)`)
  - `transcodeToWebm(string $path): string` — WebM-транскод для встроенного проигрывания
- [ ] `app/Services/ImageProcessing/Formats/` — стратегии jpg/png/gif/webp/avif/heic/webm/mp4 (интерфейсы `ImageFormat`, `VideoFormat`)
- [ ] `ImageFileRule`, `VideoFileRule` — валидация MIME + реальной природы файла (Imagick/ffprobe)
- [ ] **`ImageService` реализован по принципу Fat Service** — без `Request`, возвращает `ImageData`/`VideoData` DTO

#### 3.2. Очередь
- [ ] Job `ProcessUploadedPostJob` (очередь `images`) — ImageService → `post_files` → `posts` → установка `tags_array`/`tags_string`
  - Использовать `#[Tries(3)]`, `#[MaxExceptions(3)]` атрибуты Laravel 13 вместо свойств
- [ ] Job `ProcessUploadedVideoJob` (очередь `video`) — VideoService → `post_files` (thumbnail, sample) → `posts`
- [ ] Job `RegeneratePreviewsJob`
- [ ] Retry: 3 попытки, exponential backoff
- [ ] Failed job → уведомление админу, `job_tasks.status = failed`

#### 3.3. Хранение
- [ ] Диск `media`: originals/previews/samples/frames
- [ ] Структура: `media/originals/{YYYY}/{MM}/{md5}.{ext}`
- [ ] Dedup по MD5
- [ ] Endpoint `GET /media/{path}` (auth + `Storage::disk('media')->response()`)
- [ ] `MediaStorage` интерфейс + `LocalMediaStorage` (реализация) + `S3MediaStorage` (заготовка)

#### 3.4. Inertia-интеграция
- [ ] `pages/posts/Create.svelte` — drag&drop (`svelte-dnd-action` или HTML5), превью для изображений и видео
- [ ] `components/posts/UploadZone.svelte`
- [ ] Прогресс загрузки через `useForm`
- [ ] После upload — редирект, real-time обновление (см. Фаза 5)

**Приёмка фазы 3:** JPG/PNG/GIF/WebP/AVIF/HEIC загружаются, превью/сэмпл генерируются, dedup работает, `/media/` раздаёт файлы, `tags_array` заполняется. WebM/MP4 загружаются, thumbnail и WebM-транскод генерируются в очереди.

---
