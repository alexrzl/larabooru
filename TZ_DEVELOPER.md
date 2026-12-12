# ТЗ для разработчика — архитектура и сложная логика
## Проект: Имиджборд (Laravel 13 + Svelte 5 + Inertia 3 + PostgreSQL)

> Этот документ описывает архитектурные решения, сложную бизнес-логику, интеграции и безопасность.
> Монотонные задачи (CRUD, миграции, UI-kit, переводы) — в `TZ_AI.md`.
> Документы выполняются параллельно; точки синхронизации отмечены 🔗.

**СУБД: PostgreSQL 16+.** Это окончательное решение, миграция с других СУБД не предусмотрена. Вся схема, поиск, индексы, триггеры и запросы проектируются под PostgreSQL.

**Медиа-стек:** `intervention/image` (драйвер `Imagick`) + `pbmedia/laravel-ffmpeg` для видео. Полный список — раздел 1.4.

---

## 1. Архитектурный контекст

### 1.1. Стек (зафиксирован, Laravel 13)
- **Backend:** Laravel 13.x (PHP 8.3+), **PostgreSQL 16+**, Redis 7+
- **Frontend:** Svelte 5, Inertia.js 3, TypeScript, Vite, TailwindCSS 4, shadcn-svelte
- **Real-time:** Laravel Reverb (`^1.11`) + Laravel Echo
- **Очереди:** Redis + Laravel Horizon (`^5.48`)
- **Поиск:** PostgreSQL `tsvector` + GIN (без внешних сервисов). Meilisearch — только если когда-либо понадобится, но не в первой версии.
- **Изображения:** `intervention/image` v4 (драйвер `Imagick`) + `intervention/image-laravel`
- **Видео:** `pbmedia/laravel-ffmpeg` v8
- **RBAC:** `spatie/laravel-permission` (`^8.3`)
- **Файлы:** локальный диск (`Storage::disk('media')`), абстракция для будущего S3
- **Аутентификация:** Laravel Fortify (`^1.38`) — сессии, 2FA, Passkeys (опционально)
- **API-аутентификация:** Sanctum (`^4.3`)
- **API-формат:** JSON:API ресурсы Laravel 13 для публичного API v1

### 1.2. Принципы
- **Stateless-приложение** — всё состояние в Redis/PostgreSQL, горизонтальное масштабирование.
- **Тяжёлые операции — в очереди** (обработка изображений/видео, генерация превью, агрегация аналитики).
- **Кэш-инвалидация через события** — модель меняется → событие → listener сбрасывает кэш.
- **Broadcast только для важных событий** — не засорять WebSocket.
- **Безопасность по умолчанию** — Policies на каждое действие, sanitization на входе, rate limiting на API.
- **Активное использование PostgreSQL:** `text[]`, `jsonb`, `tsvector`, GIN/BRIN, триггеры для `search_vector`.
- **PHP-атрибуты Laravel 13:** `#[Fillable]`, `#[Hidden]`, `#[Middleware]`, `#[Authorize]`, `#[Tries]` — предпочтительны там, где заменяют старый синтаксис.
- **TypeScript end-to-end:** типы для Inertia-props, API-ответов, route-хелперов (Wayfinder).

### 1.3. Слоистая архитектура: Thin Controllers / Fat Services

#### Назначение

Контроллеры тонкие. Бизнес-логика — в Actions и Services. Это гарантирует:

- **Переиспользование логики** между web (Inertia), API v1, jobs (очередь) и console-командами. Один и тот же `VotePostAction` вызывается из `PostController@vote`, `Api\V1\PostController@vote` и `ModeratePostCommand`.
- **Тестируемость без HTTP** — сервис тестируется без `Request`/`Response`.
- **Отсутствие дублирования** — правила живут в одном месте.
- **Предсказуемость изменений** — меняется сервис, а не 5 контроллеров.
- **Соблюдение props-контракта** (раздел 10) — контроллер получает данные из сервиса и передаёт в Svelte.

#### Что делает контроллер (только это)

1. Получает `FormRequest` (валидация уже выполнена).
2. Проверяет авторизацию (`Policy` через `#[Authorize]`).
3. Вызывает **один** Action или Service.
4. Возвращает `redirect` / `Inertia::render` / `Resource`.

```php
class PostController extends Controller
{
    #[Authorize('create', Post::class)]
    public function store(StorePostRequest $request, CreatePostAction $action)
    {
        $post = $action->execute(
            user: $request->user(),
            file: $request->file('image'),
            data: $request->validated(),
        );

        return redirect()->route('posts.show', $post);
    }
}
```

#### Что НЕ делает контроллер

- ❌ Прямые `Model::create()`, `->update()`, `->delete()` в нетривиальных сценариях (для простого `update` на 2–3 поля — допустимо; всё остальное — через Action)
- ❌ `if/else` бизнес-правил
- ❌ `DB::transaction()` — только внутри Action/Service
- ❌ `broadcast(...)` — только через сервис или listener
- ❌ `Cache::forget()` — только через observers/listeners
- ❌ Оркестрация нескольких моделей (создать пост + теги + файлы + историю) — это одна транзакция в Action
- ❌ Сложные `where(...)` — это `scope` на модели или метод Service/Repository
- ❌ Работа с медиа (Imagick, FFmpeg) — только через `ImageService`/`VideoService`

#### Слои

```
HTTP-слой         →  Controller (тонкий)
                     FormRequest (валидация)
                     Policy (авторизация)
                     Resource (трансформация)
         ↓
Прикладной слой   →  Action (одно атомарное действие, метод execute())
                     Service (группа связанных операций, несколько методов)
         ↓
Доменный слой     →  Eloquent-модели, scopes
                     Domain exceptions (app/Exceptions/)
         ↓
Инфраструктура    →  Repositories (если нужны — по решению Фазы 0)
                     Jobs (асинхронная работа)
                     Observers / Listeners (побочные эффекты)
```

#### Action vs Service vs Job vs Command vs Observer

| Тип                     | Когда использовать                                    | Один / несколько методов | Пример                                                                                                                                        |
|-------------------------|-------------------------------------------------------|--------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------|
| **Action**              | Одно атомарное бизнес-действие                        | 1 (`execute`)            | `VotePostAction`, `CreatePostAction`, `ResolveFlagAction`, `BanUserAction`, `UpdatePostTagsAction`                                            |
| **Service**             | Группа связанных операций над одной доменной областью | 2+                       | `ImageService` (process/preview/sample/frames), `TagResolverService` (resolve/implications/normalize), `GeometryService` (validate/normalize) |
| **Job**                 | Асинхронная работа, запуск через очередь              | 1 (`handle`)             | `ProcessUploadedPostJob`, `RecomputeRelatedTagsJob`, `AggregateDailyAnalyticsJob`                                                             |
| **Command**             | Операция по расписанию или из CLI                     | 1 (`handle`)             | `RecomputeAllCountersCommand`, `CleanupOldAnalyticsCommand`                                                                                   |
| **Observer / Listener** | Реакция на доменное событие (побочный эффект)         | 1–2                      | `PostObserver` (счётчики), `PostVoteObserver` (score), `SendDmailNotification` (listener)                                                     |

**Правило:** если операция используется в 2+ местах (контроллер + job, API + Inertia, web + command) — она **обязана** быть в Action/Service.

**Правило Action vs Service:** если класс имеет больше 1 публичного метода — это Service, не Action. Если Action разрастается до 300+ строк или нескольких публичных методов — разбить на несколько Action.

#### Структура директорий

```
app/
├── Actions/                     # одно действие = один класс = один публичный метод
│   ├── Posts/
│   │   ├── CreatePostAction.php
│   │   ├── UpdatePostTagsAction.php
│   │   ├── VotePostAction.php
│   │   └── FavoritePostAction.php
│   ├── Tags/
│   │   ├── ApproveTagAliasAction.php
│   │   ├── ApproveTagImplicationAction.php
│   │   └── MassEditTagsAction.php
│   ├── Moderation/
│   │   ├── FlagPostAction.php
│   │   ├── ResolveFlagAction.php
│   │   ├── BanUserAction.php
│   │   └── BanIpAction.php
│   ├── Notes/
│   │   └── SaveNoteAction.php
│   └── Artists/
│       └── MergeArtistsAction.php
├── Services/                    # группа операций
│   ├── ImageProcessing/
│   │   ├── ImageService.php
│   │   ├── VideoService.php
│   │   └── Formats/
│   ├── Search/
│   │   └── PostSearchService.php
│   ├── Tags/
│   │   ├── TagResolverService.php
│   │   └── RelatedTagsService.php
│   ├── Notes/
│   │   └── GeometryService.php
│   ├── Artists/
│   │   └── UrlNormalizerService.php
│   └── Analytics/
│       └── AnalyticsService.php
├── DTOs/                        # для передачи данных service → controller
│   ├── PostData.php
│   ├── ImageData.php
│   ├── VideoData.php
│   └── TagResolutionResult.php
├── Exceptions/                  # доменные исключения
│   ├── DuplicatePostException.php
│   ├── InsufficientScoreException.php
│   ├── InvalidGeometryException.php
│   └── InvalidMediaFileException.php
├── Http/
│   ├── Controllers/             # тонкие
│   ├── Requests/
│   └── Resources/
├── Jobs/
├── Observers/
├── Listeners/
├── Policies/
└── Models/
```

#### Правила

1. **Actions и Services не зависят от HTTP.** Не принимают `Request`, не возвращают `Response`. Принимают DTO / Eloquent-модели / скаляры. Возвращают модель / DTO / `void`.
2. **Actions и Services не кидают HTTP-исключения.** Только доменные (`app/Exceptions/`). Преобразование в HTTP-коды — в контроллере или глобальном handler (`bootstrap/app.php`).
3. **Транзакции — внутри Action/Service** (`DB::transaction()`), не в контроллере.
4. **Композиция разрешена.** Action может вызывать другие Actions. Service может использовать Actions. Обратное — нет.
5. **Events** — Action/Service `dispatch()`-ит события, Listeners реагируют.
6. **DTO** — для возврата из сервиса, когда Eloquent-модели недостаточно (например, результат резолва тегов: `TagResolutionResult`). DTO — readonly-классы с типизированными свойствами.
7. **Максимум 300 строк на Action/Service.** Превышение → разбить.
8. **Тесты:**
   - **Feature-тест Action/Service** — обязателен. Тестируется без HTTP (`$action->execute(...)` → проверка результата + побочных эффектов).
   - **Feature-тест контроллера** — фокус на HTTP (валидация, авторизация, формат ответа, redirect). Бизнес-правила не дублируются в тестах контроллера.
9. **Feature-тест контроллера** проверяет только, что контроллер **вызвал** нужный Action/Service (через `$this->mock(...)` или проверку побочного эффекта).
10. **Никакой бизнес-логики в FormRequest.** Только правила валидации + (опционально) `prepareForValidation` для нормализации входных данных.

#### Антипаттерны (запрещено)

**Fat Controller:**
```php
// ❌ Вся логика в контроллере
public function store(Request $request)
{
    $validated = $request->validate([...]);
    $file = $request->file('image');
    $md5 = md5_file($file->getRealPath());
    if (Post::where('md5', $md5)->exists()) {
        return back()->withErrors(['image' => 'Duplicate']);
    }
    $image = Image::decode($file);                                  // Intervention Image v4
    $preview = $image->scale(width: 200)->encodeUsingFormat(Format::WEBP);
    // ... 50 строк
}

// ✅ Thin Controller + Action
public function store(StorePostRequest $request, CreatePostAction $action)
{
    $post = $action->execute($request->user(), $request->file('image'), $request->validated());
    return redirect()->route('posts.show', $post);
}
```

**Service зависит от Request:**
```php
// ❌
class CreatePostAction
{
    public function execute(Request $request): Post { ... }
}

// ✅
class CreatePostAction
{
    public function execute(User $user, UploadedFile $file, array $data): Post { ... }
}
```

**Побочные эффекты в контроллере:**
```php
// ❌
public function vote(Post $post)
{
    $post->increment('score');
    broadcast(new PostScoreChanged($post));
    Cache::forget("post:{$post->id}");
    return back();
}

// ✅
public function vote(Post $post, VotePostAction $action)
{
    $action->execute($post, auth()->user());
    return back();
}
```

**Action с несколькими публичными методами:**
```php
// ❌ Это уже Service, а не Action
class PostAction
{
    public function create(...) { ... }
    public function update(...) { ... }
    public function delete(...) { ... }
}

// ✅
class CreatePostAction { public function execute(...) { ... } }
class UpdatePostAction { public function execute(...) { ... } }
class DeletePostAction { public function execute(...) { ... } }
```

#### Связь с props-контрактом (раздел 10)

- **Контроллер** = тонкий: получил данные из Action/Service → обернул в Resource → передал в Svelte через `Inertia::render`.
- **Action/Service** не знают о props. Они возвращают модель/DTO. Контроллер решает, какие поля попадут в props.
- Изменение логики в Action/Service **не меняет props**, если не меняется набор данных на выходе. Если меняется — обновить контракт (раздел 10.4).

### 1.4. Медиа-зависимости и библиотеки

> Проект — медийный имиджборд (изображения, GIF, видео). Все библиотеки и системные зависимости должны быть зарегистрированы на Фазе 1 и установлены в Docker-образе. Никаких «своих» реализаций обработки медиа — только проверенные сторонние библиотеки (см. обоснование в ADR).

#### 1.4.1. Системные зависимости (Docker + хост)

| Компонент                       | Назначение                                                               | Проверка                                 |
|---------------------------------|--------------------------------------------------------------------------|------------------------------------------|
| **PHP 8.3+**                    | Минимальная версия                                                       | `php -v`                                 |
| **ext-imagick**                 | Основной драйвер для изображений и анимаций                              | `php -m \| grep imagick`                 |
| **ext-exif**                    | Чтение EXIF (ориентация, метаданные)                                     | `php -m \| grep exif`                    |
| **ext-fileinfo**                | Определение реального MIME-типа файла                                    | `php -m \| grep fileinfo`                |
| **ext-mbstring**                | Требование Intervention Image                                            | `php -m \| grep mbstring`                |
| **ImageMagick (binaries)**      | Поддержка AVIF/HEIC/WebP, CMYK, ICC-профили                              | `convert -version` или `magick -version` |
| **FFmpeg + ffprobe (binaries)** | Обработка видео, извлечение кадров, метаданные                           | `ffmpeg -version`, `ffprobe -version`    |
| **libvips (опционально)**       | Драйвер с более высокой производительностью для изображений (на будущее) | `vips -v`                                |
| **ExifTool (опционально)**      | Расширенное чтение/запись метаданных (EXIF, IPTC, XMP, ICC)              | `exiftool -ver`                          |

**Dockerfile (фрагмент):**
```dockerfile
RUN apt-get update && apt-get install -y \
    imagemagick \
    ffmpeg \
    libvips \
    libimage-exiftool-perl \
    && docker-php-ext-install exif fileinfo mbstring \
    && pecl install imagick \
    && docker-php-ext-enable imagick
```

**`php.ini` (обязательно):**
```ini
extension=imagick.so
extension=exif.so
extension=fileinfo.so
extension=mbstring.so
```

#### 1.4.2. Composer-пакеты

Установить на **Фазе 1** (инфраструктура), до начала Фазы 3 (обработка изображений):

```bash
# Основной стек изображений (Laravel 13 уже включает фасад Image,
# но библиотека должна быть установлена явно для расширенных операций)
composer require intervention/image:^4.0
composer require intervention/image-laravel:^4.0

# Анимации (GIF, анимированный WebP) — часть Intervention Image v4,
# отдельный пакет не требуется: driver-imagick поддерживает анимации «из коробки»

# Видео
composer require pbmedia/laravel-ffmpeg:^8.0
composer require pawlox/video-thumbnail:^1.0   # опционально: только превью видео

# Метаданные (опционально, если нужен расширенный EXIF/IPTC/XMP)
composer require lychee-org/php-exif:^0.4       # или PHPExif

# Медиа-библиотека (обязательно — ADR-0007: файлы и конверсии постов)
composer require spatie/laravel-medialibrary:^11.0
```

> **Важно:** `pbmedia/laravel-ffmpeg` требует установленного `php-ffmpeg/php-ffmpeg` (устанавливается как зависимость) и **системных** `ffmpeg` + `ffprobe`. Пути настраиваются в `.env`: `FFMPEG_PATH=/usr/bin/ffmpeg`, `FFPROBE_PATH=/usr/bin/ffprobe`.

> **Граница с `post_files` (ADR-0007):** `spatie/laravel-medialibrary` отвечает за привязку файлов к моделям, генерацию конверсий и очистку файлов; `post_files` (раздел 4.3) остаётся **источником истины по метаданным** поста (`type`, `disk`, `path`, `width`, `height`, `size`, `crc32`, `metadata`) и единственной таблицей, которую читают `PostResource`/`PostDetailResource`. Один и тот же путь не дублируется в обеих таблицах.

#### 1.4.3. Матрица: тип медиа → библиотека → формат результата

| Тип медиа                 | Форматы                    | Основная библиотека                                                 | Выходные артефакты                                                                                                              |
|---------------------------|----------------------------|---------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------|
| **Статичные изображения** | JPG, PNG, WebP, AVIF, HEIC | `intervention/image` (драйвер `Imagick`) + `Image` фасад Laravel 13 | `preview` (200×200), `sample` (1500×1500), оригинал                                                                             |
| **Анимации**              | GIF, анимированный WebP    | `intervention/image` (драйвер `Imagick`, `decodeAnimation: true`)   | `preview` (первый кадр), `sample` (анимированный, сжатый), кадры (`post_frames`)                                                |
| **Видео**                 | WebM, MP4                  | `pbmedia/laravel-ffmpeg`                                            | `preview` (кадр-обложка), `sample` (WebM-транскод для встроенного проигрывания), метаданные (длительность, разрешение, битрейт) |
| **Метаданные**            | Все форматы                | `lychee-org/php-exif` + `exiftool` (опционально)                    | EXIF (ориентация, камера), ICC (цветовой профиль), XMP (права, автор)                                                           |
| **Определение MIME**      | Все форматы                | `ext-fileinfo` (`finfo_file`) + magic bytes                         | `image/jpeg`, `video/webm`, `image/gif` и т.д.                                                                                  |

#### 1.4.4. Конфигурация

**`config/intervention-image.php`:**
```php
return [
    'driver' => \Intervention\Image\Drivers\Imagick\Driver::class, // не GD
    'options' => [
        'autoOrientation' => true,   // поворот по EXIF
        'decodeAnimation' => true,   // читать анимации как анимации
        'backgroundColor' => 'ffffff',
        'strip' => false,            // сохранять метаданные (для истории)
    ],
];
```

**`config/laravel-ffmpeg.php`:**
```php
return [
    'ffmpeg' => [
        'binaries' => env('FFMPEG_PATH', '/usr/bin/ffmpeg'),
        'threads' => 12,
    ],
    'ffprobe' => [
        'binaries' => env('FFPROBE_PATH', '/usr/bin/ffprobe'),
    ],
    'timeout' => 3600,
];
```

**`.env` (медиа):**
```env
IMAGE_DRIVER=imagick
FFMPEG_PATH=/usr/bin/ffmpeg
FFPROBE_PATH=/usr/bin/ffprobe
MEDIA_DISK=media
MEDIA_MAX_IMAGE_SIZE=50M
MEDIA_MAX_VIDEO_SIZE=500M
MEDIA_ALLOWED_IMAGE_EXTENSIONS=jpg,jpeg,png,gif,webp,avif,heic
MEDIA_ALLOWED_VIDEO_EXTENSIONS=webm,mp4
```

#### 1.4.5. Чего НЕ делать

- ❌ **Своя реализация обработки изображений** — только сторонние библиотеки.
- ❌ **GD-драйвер по умолчанию** — он не поддерживает анимации «из коробки», медленнее на больших файлах, не читает CMYK/ICC.
- ❌ **`exec('convert ...')` напрямую** — использовать Intervention Image / Laravel FFMpeg.
- ❌ **Хранить оригиналы без метаданных** — `strip: false`, чтобы сохранить EXIF для истории.
- ❌ **Обрабатывать видео синхронно в HTTP-запросе** — только через очередь (`ProcessUploadedPostJob`).

#### 1.4.6. Чек-лист проверки (Фаза 1, до Фазы 3)

- [ ] `php -m` показывает `imagick`, `exif`, `fileinfo`, `mbstring`
- [ ] `imagick` версия ≥ 3.7, поддерживает AVIF/HEIC (`identify -list format | grep -E 'AVIF|HEIC'`)
- [ ] `ffmpeg -version` и `ffprobe -version` доступны, пути прописаны в `.env`
- [ ] `composer show intervention/image intervention/image-laravel pbmedia/laravel-ffmpeg` — все установлены
- [ ] `config/intervention-image.php` — драйвер `Imagick`, `decodeAnimation: true`
- [ ] `config/laravel-ffmpeg.php` — пути к бинарникам
- [ ] Тестовый файл JPG/PNG/GIF/WebP/AVIF/HEIC обрабатывается через `Image::decodePath(...)` (Intervention Image v4; в v3 было `fromPath()`)
- [ ] Тестовый файл WebM/MP4 обрабатывается через `FFMpeg::fromDisk(...)`
- [ ] Анимированный GIF читается с `decodeAnimation: true`, кадры извлекаются
- [ ] Docker-образ собирается, все бинарники на месте

---

## 2. Roadmap

### ФАЗА 0. Архитектурные решения и документация 🔗

- [ ] Утвердить финальную схему БД (раздел 4)
- [ ] Утвердить список ролей и разрешений (раздел 5)
- [ ] Утвердить список broadcast-каналов и событий (раздел 6)
- [ ] Утвердить форматы геометрии заметок (раздел 7.3)
- [ ] Утвердить формат `tags_string` / `tags_array` в `posts`
- [ ] Утвердить формат ответа API (JSON:API — раздел 7.1)
- [ ] Решить по Passkeys: включать на старте (Fortify `Features::passkeys()`) или заложить поля в миграции, а включить позже
- [ ] **Зафиксировать медиа-стек** (раздел 1.4): выбрать драйвер (`Imagick` — рекомендуется, `libvips` — опционально), подтвердить необходимость `Spatie Media Library` (если да — добавить в 1.4.2), подтвердить поддержку видео на старте (WebM/MP4)
- [ ] **Создать `docs/props-contract.md`** — зафиксировать props для ключевых страниц (раздел 10.3)
- [ ] **Согласовать формат псевдокода** (раздел 11) и правило «AI пишет псевдокод для задач из списка `TZ_AI.md` 0.5»
- [ ] Создать ADR в `docs/adr/`: real-time (Reverb), поиск (`tsvector`), хранение файлов (локальный диск), RBAC (spatie), JSON:API, медиа-стек (Imagick + FFMpeg)
- [ ] Согласовать окружения: dev / staging / prod
- [ ] Согласовать провайдера email (SMTP / Mailgun / Postmark)
- [ ] Решить по 2FA
- [ ] Решить по гостевому доступу
- [ ] Решить по регистрации: открытая / инвайты / аппрув
- [ ] Решить по видео-постам (WebM/MP4): поддерживать на старте или только изображения/GIF
- [ ] Решить по лимитам загрузки для ролей
- [ ] Решить по хостингу

**Приёмка фазы 0:** ADR-файлы созданы, `docs/props-contract.md` создан, формат псевдокода согласован, медиа-стек зафиксирован.

---

### ФАЗА 1. Инфраструктура и DevOps

#### 1.1. Docker-окружение
- [ ] `docker-compose.yml`: app (php-fpm, PHP 8.3+), nginx, **postgres:16**, redis:7, horizon, reverb, vite (dev)
- [ ] `Dockerfile` multi-stage (dev с Xdebug, prod без)
- [ ] Volumes для `storage/app/media` (dev — bind, prod — volume)
- [ ] `.dockerignore`, `Makefile` (`make up`, `make migrate`, `make test`)
- [ ] Инициализационный SQL для dev: `CREATE EXTENSION IF NOT EXISTS pg_trgm;`
- [ ] **Установить системные медиа-зависимости** (см. 1.4.1): `imagemagick`, `ffmpeg`, `libvips`, `libimage-exiftool-perl`, PHP-расширения `imagick`, `exif`, `fileinfo`, `mbstring`
- [ ] **Установить Composer-пакеты медиа-стека** (см. 1.4.2): `intervention/image`, `intervention/image-laravel`, `pbmedia/laravel-ffmpeg`, `spatie/laravel-medialibrary` (обязательно — ADR-0007)
- [ ] **Опубликовать и настроить** `config/intervention-image.php` (драйвер `Imagick`, `decodeAnimation: true`)
- [ ] **Опубликовать и настроить** `config/laravel-ffmpeg.php` (пути к `ffmpeg`/`ffprobe`)
- [ ] **Опубликовать** `config/media-library.php` и выполнить миграции пакета (таблица `media`); границы с `post_files` — по ADR-0007
- [ ] **Прописать в `.env`** `IMAGE_DRIVER`, `FFMPEG_PATH`, `FFPROBE_PATH`, `MEDIA_*` (см. 1.4.4)
- [ ] **Пройти чек-лист 1.4.6** — все пункты зелёные

#### 1.2. CI/CD
- [ ] GitHub Actions (или GitLab CI): Pint, PHPStan level 6+, Pest, TypeScript check (`tsc --noEmit`), Vite build
- [ ] Покрытие (`--coverage --min=70`)
- [ ] Сборка Docker-образа и пуш в registry (master)
- [ ] Автодеплой на staging (по тегу/ветке)

#### 1.3. Конфигурация (Laravel 13: без Kernel, всё в `bootstrap/app.php`)
- [ ] `.env.example` для всех окружений
- [ ] `config/app.php` (timezone, URL)
- [ ] `config/database.php` — pgsql (пул подключений, `sslmode` для prod)
- [ ] `config/filesystems.php` — диск `media` (`local`), заготовка `s3`
- [ ] `config/broadcasting.php` — Reverb
- [ ] `config/horizon.php` — очереди `default`, `images`, `video`, `analytics`, `notifications`, супервизоры
- [ ] `config/reverb.php`
- [ ] `config/fortify.php` — features, включая `passkeys` (если решено)
- [ ] Регистрация middleware, exceptions, schedule — в `bootstrap/app.php` (никакого `app/Http/Kernel.php`)

#### 1.4. Мониторинг и логи
- [ ] Sentry (backend + frontend)
- [ ] Structured logging (JSON) — `config/logging.php`
- [ ] Health-check `/health` (PostgreSQL `SELECT 1`, Redis ping, диск, очередь)
- [ ] Horizon dashboard (защищён `auth` + `role:admin`)

**Приёмка фазы 1:** `docker compose up` поднимает всё, `make test` зелёный в CI, health-check 200, чек-лист 1.4.6 пройден.

---

### ФАЗА 2. Аутентификация и авторизация 🔗

#### 2.1. Аутентификация (Fortify ^1.38)
- [ ] Laravel Fortify: регистрация, логин, восстановление пароля (starter kit уже включает)
- [ ] Email-верификация (опционально, конфигом)
- [ ] Rate limiting на login/register/forgot
- [ ] 2FA (TOTP) — если решено на Фазе 0
- [ ] **Passkeys (Laravel 13):** если решено — включить `Features::passkeys()` в `config/fortify.php`, добавить UI на странице логина/настроек
- [ ] Сессии в Redis
- [ ] Sanctum: конфиг, токены для API
- [ ] Middleware `EnsureEmailIsVerified`, `EnsureUserIsNotBanned`
- [ ] Логирование IP при логине → `ip_logs`

#### 2.2. RBAC
- [ ] `spatie/laravel-permission` (`^8.3`): настройка
- [ ] Seeder ролей/разрешений (раздел 5.2)
- [ ] Middleware `role:admin` для админских маршрутов
- [ ] Policies:
  - [ ] `PostPolicy` (view, create, update, delete, vote, favorite, flag)
  - [ ] `CommentPolicy`, `TagPolicy`, `TagAliasPolicy`, `TagImplicationPolicy`
  - [ ] `ArtistPolicy`, `PoolPolicy`, `NotePolicy`, `DmailPolicy`
  - [ ] `ForumTopicPolicy`, `UserPolicy`, `AnalyticsPolicy`
- [ ] **Использовать `#[Authorize]` атрибут** на методах контроллеров вместо `$this->authorize()`, где это уместно (Laravel 13)
- [ ] Feature-тесты: каждый запрет — 403 для не-владельца роли
- [ ] **Проверить, что все контроллеры, где есть бизнес-логика, делегируют её в Action/Service** (см. раздел 1.3)

#### 2.3. Интеграция с Inertia
- [ ] `HandleInertiaRequests`: `auth.user` (id, name, permissions), `roles`, `flash`, `locale`, `translations` — см. раздел 10.2
- [ ] Svelte-стор `useAuth.ts` с типами
- [ ] **Правило**: при изменении props в любом контроллере — обновить `interface Props` в Svelte-странице и `assertInertia`-тест (раздел 10.4)

**Приёмка фазы 2:** все Policies протестированы, роли работают, DMail недоступен чужому, Passkeys работают (если включены).

---

### ФАЗА 3. Обработка изображений и медиа

> **Стек обработки медиа зафиксирован в 1.4.** Для изображений и анимаций — `intervention/image` (драйвер `Imagick`), для видео — `pbmedia/laravel-ffmpeg`, для MIME — `ext-fileinfo` + magic bytes. Никаких «своих» реализаций.
>
> `ImageService` использует `ImageManager` (Intervention Image) и фасад `Image` (Laravel 13) для изображений/анимаций и `FFMpeg` (Laravel FFMpeg) для видео.

#### 3.1. Сервисы обработки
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

### ФАЗА 4. Поиск и кэширование (PostgreSQL)

#### 4.1. Полнотекстовый поиск
- [ ] Функция PostgreSQL `update_post_search_vector()` — формирует `search_vector` из `tags_string` + `source` (вес A — теги, вес B — source)
- [ ] Триггер `posts_search_vector_trigger` (BEFORE INSERT OR UPDATE)
- [ ] Аналогичные триггеры для `comments`, `forum_topics`, `forum_posts`, `pools`, `notes`, `tags`
- [ ] GIN-индексы на все `search_vector`
- [ ] Опционально: `CREATE EXTENSION pg_trgm;` для нечёткого поиска тегов (similarity)
- [ ] `app/Services/Search/PostSearchService.php`:
  - `searchByTags(array $tags)` — построение запроса по `tags_array` с операторами `@>` (содержит) и `&&` (пересекается)
  - Поддержка булевой логики тегов (`+` обязательно, `-` исключить) через `tags_array @> ARRAY[...]` и `NOT tags_array && ARRAY[...]`
  - `searchFulltext(string $query)` — `to_tsvector @@ to_tsquery`
  - `searchCombined(...)` — комбинированный поиск
- [ ] API `/api/v1/posts/search` с cursor-пагинацией (JSON:API)
- [ ] Svelte `components/tags/TagInput.svelte` — автодополнение через `/api/v1/tags/autocomplete` (debounce 200ms), endpoint использует `pg_trgm` similarity для опечаток

#### 4.2. Кэш связанных тегов
- [ ] `app/Services/Tags/RelatedTagsService.php`:
  - `compute(Tag $tag): array` — top N тегов, часто встречающихся вместе (через `JOIN post_tag` с `GROUP BY` + `HAVING COUNT`)
  - Запись в `tags.cached_related` (jsonb) + `cached_related_expires_at`
- [ ] Job `RecomputeRelatedTagsJob` — вызывается при обновлении постов
- [ ] Listener на `PostTagsUpdated` — сбрасывает кэш затронутых тегов

#### 4.3. Счётчики
- [ ] `Tag::post_count` / `safe_post_count` — через `PostObserver`
- [ ] `Pool::post_count` — через observer
- [ ] `Post::score` / `favorites_count` — через `PostVoteObserver`, `FavoriteObserver`
- [ ] Ночной Job `RecomputeAllCountersJob`

#### 4.4. Redis-кэш
- [ ] Cache tags: `post:{id}`, `tag:{id}`, `user:{id}`
- [ ] `PostRepository` — `findCached`, `invalidateCache`
- [ ] TTL: пост — 1 час, тег — 1 час, счётчики — 5 минут

**Приёмка фазы 4:** поиск по тегам с булевой логикой работает; полнотекст через `tsvector` возвращает релевантные результаты; счётчики обновляются автоматически; кэш инвалидируется.

---

### ФАЗА 5. Real-time (Reverb ^1.11) 🔗

#### 5.1. Broadcast-события (13 — эталон: раздел 6 + ADR-0021)
- [ ] `CommentPosted`, `NoteUpdated`, `PostStatusChanged`, `PostScoreChanged` — канал `post.{postUlid}`
- [ ] `ForumReplyPosted` — `forum.topic.{topicUlid}`
- [ ] `PostFlagged`, `CommentFlagged` — `moderation.queue`
- [ ] `DmailReceived`, `TagSubscriptionMatch`, `UserBanned` — `user.{userId}`
- [ ] `JobProgressUpdated` — `user.{userId}.jobs`
- [ ] `AnalyticsUpdated`, `JobFailed` — `admin.dashboard`
- [ ] `presence.online` (`join` / `leave`) — presence-колбэки Echo, отдельных классов PHP не требуют

> `PostUploaded` — **доменное** (не broadcast) событие: его отправляет `CreatePostAction` (раздел 11), на него подписана аналитика (8.1); в каналах раздела 6 его нет. `PostProcessed` не создаётся вовсе — смену состояния отдаёт `PostStatusChanged`. Payload'ы — таблица раздела 6 / ADR-0021.

#### 5.2. Каналы (`routes/channels.php`)
- [ ] `presence.online` — все авторизованные
- [ ] `user.{userId}` — только сам пользователь
- [ ] `user.{userId}.jobs` — только сам пользователь
- [ ] `post.{postUlid}` — публичный
- [ ] `forum.topic.{topicUlid}` — публичный
- [ ] `moderation.queue` — `role:moderator|admin`
- [ ] `admin.dashboard` — `role:admin`

#### 5.3. Реализация
- [ ] Broadcasting driver = `reverb`
- [ ] События через `ShouldBroadcast` + `broadcastOn()` + `broadcastAs()` + `broadcastWith()`
- [ ] Троттлинг для `PostScoreChanged` (раз в 5 сек через delayed job)

#### 5.4. Svelte
- [ ] `composables/useEcho.ts` — обёртка с автоотпиской, типы для событий
- [ ] `composables/usePresence.ts` — счётчик онлайн
- [ ] `stores/notifications.ts` — счётчик DMail + тосты
- [ ] Подписка на `post.{ulid}` в `pages/posts/Show.svelte`
- [ ] Подписка на `forum.topic.{ulid}` в `pages/forum/Show.svelte`
- [ ] Подписка на `user.{id}.jobs` в админке и на странице загрузки
- [ ] Подписка на `moderation.queue` в `pages/admin/flagged/Index.svelte`
- [ ] Инициализация Echo в `app.ts`: `window.Echo = new Echo({ broadcaster: 'reverb', ... })`

#### 5.5. Reverb deployment
- [ ] Docker-сервис `reverb`
- [ ] Nginx: WebSocket-proxy `/app/*` → Reverb
- [ ] Redis pub/sub для горизонтального масштабирования Reverb
- [ ] TLS (wss://) в prod

**Приёмка фазы 5:** открыты две вкладки с постом — комментарий в первой появляется во второй без перезагрузки; DMail приходит в real-time; очередь модерации обновляется у всех модераторов.

---

### ФАЗА 6. Сложная бизнес-логика

> **Все операции Фазы 6 реализуются как Actions или Services** (раздел 1.3).
> Для каждой задачи из списка `TZ_AI.md` 0.5 AI создал **псевдокод** в `docs/pseudocode/{Module}/{ActionName}.md` (раздел 11) + заготовку Action/Service с `// TODO`.
> Разработчик:
> - читает псевдокод;
> - задаёт вопросы AI, если нереализуемо или непонятно (цикл «AI уточняет»);
> - реализует логику;
> - документирует отклонения в PR и в `docs/pseudocode/`;
> - не трогает сигнатуры контроллеров (только тела Actions/Services, если требуется — обновить props-контракт, раздел 10.4).

#### 6.1. Голосование и рейтинг
- [ ] `app/Actions/Posts/VotePostAction.php` — проверка (не свой пост, не повторно), создание `PostVote`
- [ ] `PostVoteObserver` — пересчёт `posts.score`
- [ ] Уникальный constraint + обработка ошибки
- [ ] API `POST /api/v1/posts/{ulid}/vote`, `DELETE`
- [ ] Svelte `components/posts/VoteWidget.svelte` — оптимистичный UI с откатом

#### 6.2. Теги: алиасы и импликации
- [ ] `app/Services/Tags/TagResolverService.php`:
  - `resolve(array $names): array` — применение алиасов
  - `applyImplications(array $ids): array` — транзитивные импликации
  - `normalizeName(string): string` — приведение ввода к формату БД: `trim`, нижний регистр, пробелы → `_` (`Cat Ears` → `cat_ears`); формат хранения — 4.2, ADR-0010
- [ ] `app/Actions/Tags/UpdatePostTagsAction.php` — единая точка: resolve + implications + history + observers + заполнение `tags_array`/`tags_string` в каноническом порядке (категории → алфавит, ADR-0010)
- [ ] `ApproveTagAliasAction`, `ApproveTagImplicationAction` — модерация
- [ ] Применение алиаса → job переименования во всех постах + уведомление
- [ ] `MassEditTagsAction` — job с прогрессом (через `job_tasks`)

#### 6.3. Заметки (расширяемая модель)
- [ ] `app/Services/Notes/GeometryService.php`:
  - `validate(array $geometry, string $type): bool`
  - `normalize(array $geometry, string $type): array` — координаты 0..1
  - Типы: `rectangle`, `point`, `polygon`, `link`
- [ ] `app/Actions/Notes/SaveNoteAction.php` — сохранение + `note_versions` + broadcast
- [ ] Svelte `NoteEditor.svelte` — рисование прямоугольника поверх поста
- [ ] Svelte `NoteOverlay.svelte` — рендер всех заметок
- [ ] Опционально: GIN-индекс на `geometry` (jsonb_path_ops) для поиска по координатам

#### 6.4. Художники
- [ ] `app/Actions/Artists/MergeArtistsAction.php` — слияние
- [ ] `app/Services/Artists/UrlNormalizerService.php` — нормализация pixiv/twitter/danbooru URL
- [ ] Observer на `ArtistUrl` — автонормализация

#### 6.5. Модерация
- [ ] `FlagPostAction` — создание `FlaggedPostDetail` + broadcast
- [ ] `ResolveFlagAction` — удаление/одобрение + лог
- [ ] `BanUserAction` — `Ban` + инвалидация сессий + broadcast
- [ ] `BanIpAction`
- [ ] `AutoFlagPostJob` — автоправила по количеству жалоб

**Приёмка фазы 6:** голосование с ограничениями; применение алиаса тега переименовывает во всех постах; заметки валидируются по типу; модерация логируется. Actions/Services не зависят от `Request`/`Response`. Отклонения от псевдокода задокументированы.

---

### ФАЗА 7. API v1 (JSON:API, Sanctum)

#### 7.1. Аутентификация API
- [ ] Sanctum (`^4.3`): `/api/v1/auth/login`, `/logout`, `/tokens`
- [ ] `EnsureApiAbility` — по abilities токена
- [ ] Rate limits: `api` (60/мин), `api-authenticated` (300/мин), `api-upload` (10/мин)

#### 7.2. Эндпоинты (JSON:API)
- [ ] `/api/v1/posts` — list (cursor), create, show, update, destroy, vote, favorite, flag, search
- [ ] `/api/v1/tags` — list, show, autocomplete, related
- [ ] `/api/v1/tag_aliases`, `/api/v1/tag_implications` — CRUD + approve/reject
- [ ] `/api/v1/artists`, `/api/v1/artists/{ulid}/urls`
- [ ] `/api/v1/comments`, `/api/v1/forum_topics`, `/api/v1/forum_posts`
- [ ] `/api/v1/pools` — CRUD + add/remove posts
- [ ] `/api/v1/notes` — CRUD + versions
- [ ] `/api/v1/dmails`
- [ ] `/api/v1/users` — list (admin), show, settings, blacklist
- [ ] `/api/v1/admin/*` — модерация, баны, job_tasks, analytics
- [ ] Все ответы — через `JsonApiResource` (Laravel 13), с `data.type`, `data.id`, `attributes`, `relationships`, `links`

#### 7.3. Документация
- [ ] Scribe (`knuckleswtf/scribe`) — OpenAPI + HTML
- [ ] Группировка, примеры запросов/ответов (JSON:API)
- [ ] Публикация `/docs` (в prod — только для админа)

**Приёмка фазы 7:** все эндпоинты документированы, Postman-коллекция выгружена, форматы соответствуют JSON:API, тесты проверяют структуру ответа.

---

### ФАЗА 8. Аналитика

#### 8.1. Сбор событий
- [ ] `app/Services/Analytics/AnalyticsService.php` — `track(string $event, array $props = [], ?Model $subject = null)` → очередь
- [ ] Job `RecordAnalyticsEventJob` → `analytics_events`
- [ ] Middleware `TrackPageView` на Inertia GET (кроме админки и API)
- [ ] Listeners: `PostUploaded`, `PostVote`, `CommentPosted`, `UserRegistered`, `UserLoggedIn`

#### 8.2. Агрегация
- [ ] Job `AggregateDailyAnalyticsJob` — 03:00, агрегирует в `analytics_daily_aggregates`
- [ ] Метрики: `posts.uploaded`, `posts.viewed`, `users.registered`, `users.active`, `comments.posted`, `searches.count`
- [ ] Retention: `analytics_events` — 90 дней (BRIN-индекс ускоряет удаление по дате), агрегаты — бессрочно

#### 8.3. Дашборд
- [ ] `Admin\AnalyticsController` — данные за период
- [ ] `pages/admin/analytics/Dashboard.svelte` — LayerChart или Chart.js:
  - Пользователи (line)
  - Посты (line + bar)
  - Топ-20 тегов (bar)
  - Топ-10 постов по score (table)
- [ ] Фильтры: день / неделя / месяц / произвольный

#### 8.4. Внешняя аналитика
- [ ] Plausible/Umami — скрипт в `AppLayout.svelte` (только prod), URL из `config('analytics.external.url')`
- [ ] Отключаемо через `config('analytics.external.enabled')`

**Приёмка фазы 8:** дашборд показывает реальные данные, события не теряются, внешний скрипт работает.

---

### ФАЗА 9. Безопасность

#### 9.1. Санитизация
- [ ] `spatie/laravel-html-sanitizer` или HTML Purifier
- [ ] Санитизация `comments.body`, `forum_posts.body`, `notes.body`, `dmails.body`, `pools.description`
- [ ] Whitelist: `p, br, strong, em, a, code, blockquote, ul, ol, li`
- [ ] Svelte: не использовать `{@html}` без явной санитизации

#### 9.2. Rate limiting
- [ ] `login` — 5/мин по IP + email
- [ ] `register` — 3/час по IP
- [ ] `upload` — 10/час user, 60/час moderator
- [ ] `api`, `api-authenticated`, `api-upload`
- [ ] `search` — 30/мин
- [ ] `comment` — 20/час user

#### 9.3. CSRF, CSP, заголовки
- [ ] CSRF — встроенный
- [ ] Middleware `SecurityHeaders`: CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy
- [ ] CSP: `default-src 'self'`, `img-src 'self' data:`, `media-src 'self'`, `script-src 'self'`, `connect-src 'self' wss://...`
- [ ] HSTS в prod

#### 9.4. SSRF-защита (batch upload по URL, если будет)
- [ ] Только `http`/`https`
- [ ] Блокировка приватных IP (10.x, 172.16-31.x, 192.168.x, 127.x, ::1)
- [ ] Ограничение размера, таймауты
- [ ] Проверка Content-Type

#### 9.5. Прочее
- [ ] Cookies: `HttpOnly`, `Secure`, `SameSite=Lax`
- [ ] Пароли — Argon2id
- [ ] Аудит админских действий в `moderation_actions`
- [ ] Проверка файлов через Imagick/ffprobe (реальная природа)

**Приёмка фазы 9:** OWASP Top 10 покрыт, тесты на XSS/CSRF зелёные, rate limits работают.

---

### ФАЗА 10. Оптимизация

- [ ] `EXPLAIN ANALYZE` для тяжёлых запросов (list постов с тегами, поиск, дашборд)
- [ ] GIN на все `search_vector`, `tags_array`
- [ ] B-tree `posts(status, created_at DESC)`
- [ ] B-tree `posts(user_id)`, `comments(post_id, created_at DESC)`, `dmails(to_id, has_seen)`
- [ ] BRIN `analytics_events(created_at)`
- [ ] Unique `posts(md5)`, `tags(name)`, `tags(slug)`
- [ ] `Cache::remember()` для топ-тегов, счётчиков, related
- [ ] `Model::preventLazyLoading()` в dev
- [ ] `DB::listen()` — лог медленных запросов в dev
- [ ] `with()` / `withCount()` — избегать N+1
- [ ] CDN-заголовки `/media/*` (Cache-Control: max-age=1 год)
- [ ] Lazy-loading изображений в сетке

**Приёмка фазы 10:** list постов < 300ms (10k постов), дашборд < 1s.

---

### ФАЗА 11. Тестирование (расширенное)

- [ ] Playwright E2E:
  - Регистрация → загрузка → голос → комментарий
  - Real-time: два браузера, комментарий появляется
  - Модерация: флаг → разрешение
  - DMail: отправка → получение в real-time
  - Passkeys (если включены): регистрация ключа → вход без пароля
  - Видео: загрузка → thumbnail → воспроизведение
  - GIF: загрузка → кадры извлекаются
- [ ] Нагрузка (k6/Artillery): 100 RPS list постов, 50 WS-соединений
- [ ] OWASP ZAP baseline (если возможно)
- [ ] Покрытие ≥ 80% (backend), критические пути — 100%
- [ ] TypeScript: `tsc --noEmit` без ошибок

---

### ФАЗА 12. Production deployment

- [ ] Multi-stage Docker-образ (без dev-зависимостей, PHP 8.3+, с медиа-бинарниками)
- [ ] Nginx: gzip/brotli, WebSocket-proxy, кэш статики
- [ ] Supervisor: Horizon + Reverb + queue workers
- [ ] **Backup PostgreSQL:** `pg_dump` ежедневно + WAL-архивация (или managed PG с авто-бэкапами)
- [ ] Backup `storage/app/media` — rsync / rclone
- [ ] `docs/deploy.md` + runbook инцидентов
- [ ] Sentry + health-check + алерты
- [ ] SSL: Let's Encrypt (certbot) или Traefik auto-TLS

**Приёмка фазы 12:** staging идентичен prod, деплой из CI одной командой, откат — по тегу.

---

## 3. Порядок и параллелизм фаз

```
Фаза 0 (архитектурные решения: ADR, props-contract, формат псевдокода, медиа-стек)
  │
  ▼
Фаза 1 (инфраструктура + медиа-зависимости) ─┬──── Фаза 1-2 AI (Svelte starter kit, миграции PG)
                                              │
                                              ▼
                                    🔗 Фаза 2 (auth + RBAC + Passkeys) ──── Фаза 3-5 AI (модели, JSON:API ресурсы, UI-kit)
                                              │
                                              ▼
                                    Фаза 3 (изображения + видео) ──────── Фаза 7-8 AI (страницы, контроллеры, заготовки Actions/Services, псевдокод)
                                              │
                                              ▼
                                    Фаза 4 (поиск, PostgreSQL tsvector)
                                              │
                                              ▼
                                    Фаза 5 (real-time) ──── 🔗 нужна база AI
                                              │
                                              ▼
                                    Фаза 6 (сложная логика по псевдокоду)
                                              │
                                              ▼
                                    Фаза 7 (API JSON:API) ──── Фаза 6 AI (компоненты)
                                              │
                                              ▼
                                    Фаза 8 (аналитика) → Фаза 9 (безопасность) → Фаза 10 (оптимизация) → Фаза 11 (тесты) → Фаза 12 (deploy)
```

🔗 — точки синхронизации с AI-ТЗ.

---

## 4. Схема БД (эталон для миграций, PostgreSQL)

### 4.1. Общие принципы
- **Публичные ID:** `ulid` (`char(26)`), внутренние — `bigserial`.
- **Временные метки:** `created_at`, `updated_at` — везде.
- **Soft deletes:** только `posts.deleted_at`.
- **JSONB:** `metadata`, `properties`, `geometry`, `cached_related`, `cached_post_ids`, `aux`, `data`, `value_array`. Именно `jsonb` (не `json`) — для GIN.
- **Массивы:** `text[]` (`tags_array`, `tags_before`, `tags_after`) с GIN.
- **Полнотекст:** `tsvector` + GIN на `posts`, `tags`, `comments`, `forum_topics`, `forum_posts`, `pools`, `notes`.
- **ENUM:** через `check`-constraint на `varchar`.
- **Триггеры:** для `search_vector` — `BEFORE INSERT OR UPDATE`.
- **Passkeys:** таблица `passkeys` (из Fortify) — если включено на Фазе 0.
- **`users`:** стандартная таблица Laravel + `locale`, `last_logged_in_at` и **`handle`**
  (`varchar(32) unique not null`) — публичный идентификатор для поиска и упоминаний
  (ADR-0023; бэкфилл из e-mail, формат `[a-z0-9_.-]{3,32}`).

### 4.2. posts (эталон)
```
id                bigserial PK
ulid              char(26) unique not null
user_id           bigint FK users(id) null on delete set null
source            varchar(255) null
md5               char(32) unique null  -- ADR-0026: NULL = слот освобождён после сбоя обработки
file_ext          varchar(10) not null
file_size         bigint not null
width             int not null
height            int not null
rating            varchar(16) not null check (rating in ('safe','questionable','explicit'))
status            varchar(16) not null default 'pending' check (status in ('pending','active','flagged','deleted','failed'))  -- 'failed' — ADR-0026
visibility        varchar(16) not null default 'public' check (visibility in ('public','unlisted','private'))  -- ADR-0020
parent_id         bigint FK posts(id) null on delete set null
has_children      boolean not null default false
score             int not null default 0
favorites_count   int not null default 0
downloads_count   bigint not null default 0  -- ADR-0025
is_warehoused     boolean not null default false
tags_string       text not null default ''
tags_array        text[] not null default '{}'
search_vector     tsvector
frames_count      int null
deleted_at        timestamp null
created_at        timestamp not null
updated_at        timestamp not null
```
**Индексы:** GIN(`tags_array`), GIN(`search_vector`), btree(`status`, `created_at` DESC), btree(`user_id`), unique(`md5`), btree(`visibility`, `status`).

**Видимость поста (ADR-0020):** `public` — в листингах/поиске и по ссылке; `unlisted` — только по прямой ссылке (не в листингах/поиске); `private` — виден автору, модераторам и админам, остальным 404.

**Счётчик скачиваний (ADR-0025):** `downloads_count` растёт только на `GET /media/{path}?download=1` и только для выдаваемых версий (`post_files` типов `original`, `original_jpg`, `sample`). Inline-просмотр, `HEAD`, `Range` и ответы 404 не считаются; гость считается наравне с авторизованным, персональных данных нет.

**Сбойная обработка загрузки (ADR-0026):** после исчерпания ретраев `ProcessUploadedPostJob`/`ProcessUploadedVideoJob` пост переходит в `status = 'failed'`, а `md5` обнуляется — уникальный слот освобождается, и тот же файл можно загрузить снова. В лентах/поиске failed-пост не участвует; автор видит его по ULID, остальным — 403 (как `pending`). Temp-файл в `tmp/` переживает сбои до конца обработки (Media Library копирует его через `preservingOriginal()`) и удаляется на успехе или в `failed()`.

**Формат `tags_array` / `tags_string` (ADR-0010):**
- имена тегов в БД — нижний регистр, разделитель слов — `_` (`1girl`, `cat_ears`); пробелы внутри имён в БД не используются;
- порядок — по категории (`general` → `artist` → `copyright` → `character` → `meta`), внутри категории — по алфавиту; дубликатов нет;
- `tags_string` — тот же набор в том же порядке, склеенный **одним пробелом**, без ведущего и замыкающего пробела; пустой набор → `''`;
- пример: `tags_array = ['1girl','cat_ears','blue_eyes']` → `tags_string = '1girl cat_ears blue_eyes'`;
- оба поля заполняет **только** `UpdatePostTagsAction` (6.2); прямое обновление `tags_array` в обход Action запрещено (иначе массив и строка разъедутся);
- в интерфейсе `_` отображается как пробел (`TagPill`), в БД и API имена остаются с подчёркиваниями.

### 4.3. Дополнительно (сокращённо)
- **post_files:** `id`, `post_id`, `type` (original|preview|sample|frame), `disk`, `path`, `width`, `height`, `size`, `crc32`, `metadata` jsonb, `created_at`. Индекс `(post_id, type)`.
- **tags:** `id`, `name` unique, `slug` unique, `category` (general|artist|copyright|character|meta), `post_count`, `safe_post_count`, `cached_related` jsonb, `cached_related_expires_at`, `is_ambiguous`, `search_vector` tsvector, timestamps. GIN(`search_vector`), btree(`category`), btree(`post_count DESC`).
- **post_tag:** `post_id`, `tag_id`, PK(`post_id`, `tag_id`), индексы на оба поля.
- **notes:** `id`, `ulid`, `post_id`, `user_id`, `version`, `is_active`, `type`, `geometry` jsonb, `body`, `search_vector` tsvector, timestamps. GIN(`geometry jsonb_path_ops`) опционально, GIN(`search_vector`).
- **analytics_events:** `id`, `event_type`, `user_id`, `session_hash`, `subject_type`, `subject_id`, `properties` jsonb, `ip_hash`, `created_at`. BRIN(`created_at`).
- **passkeys:** `id`, `user_id`, `name`, `credential_id`, `public_key`, `counter`, `created_at`, `updated_at` (если Passkeys включены).
- **Полный список** — в `TZ_AI.md`, Фаза 2.

### 4.4. Триггеры и функции PostgreSQL
- [ ] `update_post_search_vector()` — обновляет `search_vector` для `posts`
- [ ] `update_comment_search_vector()` — для `comments`
- [ ] `update_forum_topic_search_vector()` — для `forum_topics`
- [ ] `update_forum_post_search_vector()` — для `forum_posts`
- [ ] `update_tag_search_vector()` — для `tags`
- [ ] `update_pool_search_vector()` — для `pools`
- [ ] `update_note_search_vector()` — для `notes`
- [ ] Все триггеры — `BEFORE INSERT OR UPDATE`
- [ ] Опционально: `pg_trgm` extension для `similarity()` в автодополнении тегов

### 4.5. Чек-лист индексов
- [ ] GIN на `posts.tags_array`
- [ ] GIN на `posts.search_vector`
- [ ] GIN на `tags.search_vector`
- [ ] GIN на `comments.search_vector`
- [ ] GIN на `forum_topics.search_vector`, `forum_posts.search_vector`
- [ ] GIN на `pools.search_vector`, `notes.search_vector`
- [ ] GIN на `notes.geometry` (jsonb_path_ops) — опционально
- [ ] B-tree `posts(status, created_at DESC)`, `posts(user_id)`
- [ ] B-tree `post_files(post_id, type)`
- [ ] B-tree `comments(post_id, created_at DESC)`
- [ ] B-tree `dmails(to_id, has_seen)`
- [ ] BRIN `analytics_events(created_at)`
- [ ] Unique `posts(md5)`, `tags(name)`, `tags(slug)`

---

## 5. Роли и разрешения

### 5.1. Роли
- `guest` — аноним (вне БД, `auth()->guest()`)
- `user` — зарегистрированный
- `moderator` — модератор
- `admin` — админ

### 5.2. Разрешения (spatie)
```
posts.view, posts.create, posts.update, posts.delete, posts.vote, posts.favorite, posts.flag
comments.create, comments.delete, comments.moderate
tags.view, tags.manage, tags.alias.manage, tags.alias.approve,
tags.implication.manage, tags.implication.approve
artists.view, artists.manage
pools.view, pools.create, pools.update, pools.delete
notes.create, notes.update, notes.delete, notes.moderate
dmails.view, dmails.create
forum.view, forum.create, forum.moderate
users.view, users.ban, users.role.update
moderation.view.queue, moderation.resolve
jobs.view, jobs.retry, jobs.cancel
analytics.view
settings.update
```

### 5.3. Матрица
| Разрешение         | guest | user | moderator | admin |
|--------------------|-------|------|-----------|-------|
| posts.view         | ✅    | ✅   | ✅        | ✅    |
| posts.create       | ❌    | ✅   | ✅        | ✅    |
| posts.delete       | ❌    | ❌   | ✅        | ✅    |
| posts.vote         | ❌    | ✅   | ✅        | ✅    |
| tags.alias.approve | ❌    | ❌   | ✅        | ✅    |
| users.ban          | ❌    | ❌   | ✅        | ✅    |
| users.role.update  | ❌    | ❌   | ❌        | ✅    |
| analytics.view     | ❌    | ❌   | ❌        | ✅    |
| settings.update    | ❌    | ❌   | ❌        | ✅    |

> Возможность голосовать/комментировать анонимам — по решению Фазы 0.

---

## 6. Real-time: каналы и события (эталон)

| Канал                     | Тип      | События                                                                             | Слушатели          |
|---------------------------|----------|-------------------------------------------------------------------------------------|--------------------|
| `presence.online`         | presence | `join`, `leave`                                                                     | Все авторизованные |
| `user.{userId}`           | private  | `DmailReceived`, `TagSubscriptionMatch`, `UserBanned`                               | Сам пользователь   |
| `user.{userId}.jobs`      | private  | `JobProgressUpdated`                                                                | Сам пользователь   |
| `post.{postUlid}`         | public   | `CommentPosted`, `NoteUpdated`, `PostStatusChanged`, `PostScoreChanged` (троттлинг) | Зрители поста      |
| `forum.topic.{topicUlid}` | public   | `ForumReplyPosted`                                                                  | Зрители темы       |
| `moderation.queue`        | private  | `PostFlagged`, `CommentFlagged`                                                     | moderator, admin   |
| `admin.dashboard`         | private  | `AnalyticsUpdated`, `JobFailed`                                                     | admin              |

**Payload'ы `broadcastWith()` (эталон; правила и обоснование — ADR-0021):**

| Событие                | Канал                        | Payload                                                                       |
|------------------------|------------------------------|-------------------------------------------------------------------------------|
| `CommentPosted`        | `post.{postUlid}`            | `{post_ulid, comment_ulid, parent_ulid, author: {handle, name}, body, created_at}` |
| `NoteUpdated`          | `post.{postUlid}`            | `{post_ulid, note_ulid, version, is_active}`                                  |
| `PostStatusChanged`    | `post.{postUlid}`            | `{post_ulid, status}`                                                         |
| `PostScoreChanged`     | `post.{postUlid}`            | `{post_ulid, new_score}`                                                      |
| `ForumReplyPosted`     | `forum.topic.{topicUlid}`    | `{topic_ulid, forum_post_ulid, parent_ulid, author: {handle, name}, body, created_at}` |
| `PostFlagged`          | `moderation.queue`           | `{post_ulid, reason, flagged_at}`                                             |
| `CommentFlagged`       | `moderation.queue`           | `{comment_ulid, post_ulid, reason, flagged_at}`                               |
| `DmailReceived`        | `user.{userId}`              | `{dmail_ulid, thread_ulid, from: {id, name}, subject}`                        |
| `TagSubscriptionMatch` | `user.{userId}`              | `{tag: {id, name}, post_ulid}`                                                |
| `UserBanned`           | `user.{userId}`              | `{user_id, reason, expires_at, banned_by}`                                    |
| `JobProgressUpdated`   | `user.{userId}.jobs`         | `{job_task_ulid, type, status, progress}`                                     |
| `AnalyticsUpdated`     | `admin.dashboard`            | `{date, metrics: [{metric, dimension, value}]}`                               |
| `JobFailed`            | `admin.dashboard`            | `{job_task_ulid, queue, job_class, error_message}`                            |

`parent_ulid` в `CommentPosted` — ULID родительского комментария (ответы, один уровень вложенности) или `null` у корневого; публичный идентификатор, не служебное поле (решение владельца 2026-11-28, ADR-0021 п. 11).

**Правила payload'ов и событий (ADR-0021):**

- внешние сущности — ULID (`post_ulid`, `comment_ulid`, `note_ulid`, `dmail_ulid`, `thread_ulid`, `forum_post_ulid`, `job_task_ulid`); внутренние id (`user_id`, `banned_by`) допустимы только в приватных каналах владельца и стаффа;
- автор на публичных каналах (`post.{ulid}`, `forum.topic.{ulid}`) — `{handle, name}`: `handle` публичный (ADR-0023), внутренний `author.id` не отдаётся (Н15 ревью 2026-11-23, ADR-0021 п. 8);
- время — ISO 8601 (UTC); списки моделей (`$model->toArray()`) в broadcast не передаются целиком;
- на публичных каналах (`post.{ulid}`, `forum.topic.{ulid}`) запрещены IP, e-mail, `md5` и служебные поля, которых нет на странице (ADR-0003, «Последствия»);
- события публичных каналов отправляются только для постов и тем, видимых гостю (`posts.visibility = public|unlisted`, ADR-0020); для `private`-постов broadcast не отправляется вовсе — публичный канал не проверяет права;
- `broadcastAs()` возвращает basename класса (`PostScoreChanged`): без него Laravel отправляет событие под полным именем (`App\Events\PostScoreChanged`), и клиент, слушающий короткое имя, ничего не получит (трейт `App\Events\Concerns\BroadcastsAsShortName`);
- в `routes/channels.php` регистрируются **базовые** имена каналов без префиксов `private-`/`presence-`: `online` (в таблице — `presence.online`), `user.{userId}`; клиент подписывается `Echo.join('online')` / `Echo.private('user.{id}')`, протокольные имена — `presence-online` / `private-user.{id}`;
- `presence.online` (`join` / `leave`) — presence-колбэки Echo, отдельных классов PHP не требуют;
- `PostUploaded` — доменное (не broadcast) событие: отправляется `CreatePostAction`, слушается аналитикой (8.1); `PostProcessed` не создаётся вовсе (смену состояния отдаёт `PostStatusChanged`);
- `CommentFlagged` — пометка комментария спамом (`comments.is_spam`); отдельной таблицы жалоб на комментарии в схеме нет;
- троттлинг `PostScoreChanged` — не чаще раза в 5 секунд (delayed job, Фаза 5.3).

---

## 7. Форматы данных

### 7.1. PostResource (JSON:API)
```json
{
  "data": {
    "type": "posts",
    "id": "01H...",
    "attributes": {
      "source": "https://...",
      "file_ext": "jpg",
      "file_size": 1048576,
      "width": 1920,
      "height": 1080,
      "rating": "safe",
      "status": "active",
      "score": 12,
      "favorites_count": 3,
      "created_at": "2024-01-15T12:00:00Z"
    },
    "relationships": {
      "tags": {
        "data": [
          {"type": "tags", "id": "01H..."},
          {"type": "tags", "id": "01H..."}
        ]
      },
      "files": {
        "data": [
          {"type": "post_files", "id": "01H..."}
        ]
      }
    },
    "links": {
      "self": "/api/v1/posts/01H..."
    }
  }
}
```

### 7.2. Pagination (cursor)
```json
{
  "data": [...],
  "meta": {
    "next_cursor": "eyJpZCI6MTAwfQ==",
    "prev_cursor": null,
    "has_more": true
  },
  "links": {
    "next": "/api/v1/posts?cursor=...",
    "prev": null
  }
}
```

### 7.3. Геометрия заметок (jsonb)
```json
// rectangle
{"x": 0.1, "y": 0.2, "w": 0.3, "h": 0.15}

// point
{"x": 0.5, "y": 0.5}

// polygon
{"points": [[0.1, 0.1], [0.3, 0.1], [0.2, 0.3]]}

// link
{"from": [0.1, 0.2], "to": [0.4, 0.5]}
```
Координаты **нормализованы** (0..1 от размеров изображения).

---

## 8. Остаточные уточнения (не блокируют старт)

- [ ] Провайдер email (SMTP / Mailgun / Postmark / SES)
- [ ] 2FA: включать на старте или позже
- [ ] Passkeys: включать на старте (Fortify `Features::passkeys()`) или позже
- [ ] Гостевой доступ: голосование/комментарии без регистрации
- [ ] Регистрация: открытая / инвайты / аппрув
- [ ] Видео-посты (WebM/MP4): поддерживать на старте или только изображения/GIF
- [ ] Лимиты загрузки для ролей
- [ ] Хостинг (VPS / bare-metal / cloud)
- [x] Spatie Media Library: **нужна** — ADR-0007 (установка — 1.4.2, Фаза 1). Границы: `media` — файлы и конверсии, `post_files` — метаданные поста

---

## 9. Глоссарий и сокращения

| Термин              | Значение                                                                            |
|---------------------|-------------------------------------------------------------------------------------|
| **Пост**            | единица контента: файл + метаданные + теги                                          |
| **PostFile**        | запись о конкретном варианте файла поста (`original`, `preview`, `sample`, `frame`) |
| **Флаг**            | жалоба на пост, попадает в `flagged_post_details`                                   |
| **Алиас тега**      | замена имени тега на другое (`nekomimi` → `cat_ears`)                               |
| **Импликация**      | правило «если тег A, то обязательно B», транзитивное                                |
| **Заметка (note)**  | область на изображении с текстом или ссылкой; координаты относительные 0…1          |
| **Пул**             | упорядоченный набор постов (серия или коллекция)                                    |
| **DMail**           | личное сообщение внутри сайта                                                       |
| **`job_tasks`**     | пользовательская длительная задача с прогрессом                                     |
| **Thin Controller** | контроллер без бизнес-логики: authorize → Action/Service → ответ (1.3)              |
| **Fat Service**     | сервис, в котором живёт домменная логика и интеграции (1.3)                         |
| **Action**          | один сценарий = один класс с методом `execute()` (1.3)                              |
| **Props contract**  | зафиксированный формат данных между PHP и Svelte (раздел 10)                        |
| **Псевдокод**       | структурированный алгоритм Action/Service на русских ключевых словах (раздел 11)    |
| **`assertInertia`** | Feature-тест, проверяющий компонент и набор ключей props                            |
| **🔗**              | точка синхронизации между разработчиком и AI                                        |

---

## 10. Inertia props contract

> Единый источник правды для props, передаваемых из контроллеров в Svelte-страницы.
> Фиксируется на Фазе 0 в файле `docs/props-contract.md`. Обновляется при изменении props в контроллере.

### 10.1. Общие правила

1. **Props — обычные `JsonResource`** (не JSON:API). Переиспользуются между Inertia и API v1.
2. **`interface Props`** в каждой Svelte-странице — с типами из контракта.
3. **Объект `can`** передаётся на каждой странице, где есть действия пользователя. Вычисляется через `Gate::allows()` на сервере — на клиенте только отображение.
4. **Глобальные props** (`auth`, `flash`) — через `HandleInertiaRequests`, не дублируются в контроллерах.
5. **Пагинация** — через стандартный `LengthAwarePaginator` или `CursorPaginator`; сериализуется в `data` / `meta` / `links`.
6. **Изменение props в контроллере** — обязательное обновление `interface Props` и feature-теста `assertInertia`. Без этого PR не проходит ревью.

### 10.2. Глобальные props (`HandleInertiaRequests`)

```typescript
interface GlobalProps {
  auth: {
    user: {
      id: number;
      name: string;
      email: string;
      avatar: string | null;    // avatar_path из user_profiles
      permissions: string[];    // из spatie
      roles: string[];          // user | moderator | admin
    } | null;
  };
  flash: {
    success?: string;
    error?: string;
    info?: string;
  };
  locale: string;
  translations: Record<string, string>;
}
```

### 10.3. Контракты ключевых страниц

#### `Posts/Index`

```typescript
interface Props {
  posts: {
    data: PostResource[];
    meta: {
      current_page: number;
      last_page: number;
      per_page: number;
      total: number;
    };
    links: { url: string | null; label: string; active: boolean }[];
  };
  filters: {
    tags: string;
    rating: string | null;
    sort: 'newest' | 'score' | 'favorites';
  };
  relatedTags: TagResource[];
  can: {
    create_post: boolean;
  };
}
```

**`PostResource` (краткий, для сетки):** `ulid`, `preview_url`, `sample_url`, `width`, `height`, `rating`, `score`, `tags` (string[]), `is_favorited` (bool), `file_ext` (для определения видео/картинки).

#### `Posts/Show`

```typescript
interface Props {
  post: PostDetailResource;
  comments: CommentResource[];
  notes: NoteResource[];
  relatedPosts: PostResource[];
  tagHistory: PostTagHistoryResource[];
  can: {
    edit: boolean;
    delete: boolean;
    vote: boolean;
    favorite: boolean;
    flag: boolean;
    comment: boolean;
    add_note: boolean;
  };
}
```

**`PostDetailResource`:** все поля `PostResource` + `source`, `file_size`, `md5`, `parent_id`, `has_children`, `favorites_count`, `downloads_count` (ADR-0025), `files: { original, preview, sample, frames }`, `tags` с категориями, `created_at`, `user` (краткий `UserResource`).

#### `Tags/Index`

```typescript
interface Props {
  tags: {
    data: TagResource[];
    meta: PaginationMeta;
    links: PaginationLinks;
  };
  categories: { value: string; label: string }[];
  filters: {
    search: string;
    category: string | null;
    sort: 'name' | 'post_count';
  };
  can: {
    manage_tags: boolean;
  };
}
```

**`TagResource`:** `id`, `name`, `slug`, `category`, `post_count`, `safe_post_count`, `is_ambiguous`, `cached_related` (по запросу).

#### `Pools/Show`

```typescript
interface Props {
  pool: PoolDetailResource;
  posts: PostResource[];
  can: {
    update: boolean;
    delete: boolean;
    add_post: boolean;
  };
}
```

**`PoolDetailResource`:** `ulid`, `name`, `description`, `post_count`, `is_public`, `creator` (краткий `UserResource`), `created_at`.

#### `Forum/TopicShow`

```typescript
interface Props {
  topic: ForumTopicResource;
  posts: ForumPostResource[];
  can: {
    reply: boolean;
    lock: boolean;
    sticky: boolean;
    moderate: boolean;
  };
}
```

#### `Admin/Flagged/Index`

```typescript
interface Props {
  flaggedPosts: {
    data: FlaggedPostResource[];
    meta: PaginationMeta;
    links: PaginationLinks;
  };
  stats: {
    total_pending: number;
    resolved_today: number;
  };
  can: {
    resolve: boolean;
  };
}
```

**`FlaggedPostResource`:** `id`, `post` (краткий `PostResource`), `reason`, `reporter` (имя), `created_at`, `is_resolved`.

> Полный список страниц и их props — в `docs/props-contract.md`. Для страниц, не покрытых контрактом на Фазе 0, props определяются по образцу `*Resource` (Фаза 5 AI-ТЗ) и фиксируются в контракте по мере готовности.

### 10.4. Правило изменения props

При изменении props в контроллере разработчик **обязан**:

- [ ] Обновить `interface Props` в соответствующей Svelte-странице.
- [ ] Обновить/добавить feature-тест `assertInertia` с `hasAll([...])`.
- [ ] Обновить `docs/props-contract.md`, если страница в нём есть.
- [ ] Убедиться, что `tsc --noEmit` проходит без ошибок.

PR без этих изменений не проходит ревью.

---

## 11. Structured pseudocode for Actions/Services

> Практика: AI описывает логику сложных Action/Service в виде структурированного псевдокода в стиле Pascal (синтаксис близок к PHP, читается без перевода).
> Разработчик реализует, задаёт уточняющие вопросы, документирует отклонения.
> Псевдокод — рекомендация, не контракт.

### 11.1. Назначение

- **Снижает двусмысленность** — прозаическое описание заменяется явной последовательностью шагов.
- **Связывает ТЗ и код** — псевдокод лежит рядом с файлом Action/Service, при изменении логики обновляется вместе с кодом.
- **Позволяет AI быть «архитектором логики»** — AI фиксирует «что и в каком порядке», программист решает «как именно в PHP/Laravel».
- **Приветствует вопросы** — если псевдокод нереализуем или непонятен, разработчик задаёт вопрос AI; AI уточняет и адаптирует.

### 11.2. Когда AI пишет псевдокод

Для алгоритмической логики (список — `TZ_AI.md`, 0.5).

**Не пишет для:** инфраструктуры, real-time архитектуры, DDL, UI/UX, простого CRUD, FormRequest-валидации.

### 11.3. Формат и соглашения

#### Ключевые слова (русские, заглавными)

| Конструкция           | Синтаксис                                                                  |
|-----------------------|----------------------------------------------------------------------------|
| Функция               | `ФУНКЦИЯ ИмяПоАнглийски(Параметр: Тип; ...): ТипРезультата ... КОНЕЦ`      |
| Процедура             | `ПРОЦЕДУРА Имя(...) ... КОНЕЦ`                                             |
| Условие               | `ЕСЛИ ... ТОГДА ... ИНАЧЕ ... КОНЕЦ_ЕСЛИ`                                  |
| Множественное условие | `ПО_ТИПУ ... : 'значение1': ... 'значение2': ... ИНАЧЕ: ... КОНЕЦ_ПО_ТИПУ` |
| Цикл по коллекции     | `ДЛЯ КАЖДОГО элемент В коллекция ЦИКЛ ... КОНЕЦ_ЦИКЛА`                     |
| Цикл с условием       | `ПОКА условие ЦИКЛ ... КОНЕЦ_ЦИКЛА`                                        |
| Возврат               | `ВЕРНУТЬ значение`                                                         |
| Транзакция            | `ТРАНЗАКЦИЯ ... КОНЕЦ_ТРАНЗАКЦИИ`                                          |
| Исключение            | `ИСКЛЮЧЕНИЕ ТипОшибки("сообщение")`                                        |
| Вызов сервиса         | `Вызвать ИмяСервиса(параметры)`                                            |
| Создание записи       | `Создать(Модель, {...})`                                                   |
| Обновление            | `Сохранить(Модель)`                                                        |
| Удаление              | `Удалить(Модель)`                                                          |
| Событие               | `ОтправитьСобытие(ТипСобытия, {...})`                                      |
| Очередь               | `ПоставитьВОчередь(ТипJob, {...})`                                         |
| Кэш                   | `ИнвалидироватьКэш("ключ")`                                                |
| Логирование           | `ЗаписатьВЛог("уровень", "сообщение", контекст)`                           |
| Комментарий           | `// текст`                                                                 |

#### Правила именования

- **Функции/процедуры** — по-английски, StudlyCase (`VotePost`, `ApplyImplications`).
- **Параметры** — по-русски, но с реальными именами полей: `Пост: Post`, `Пользователь: User`.
- **Сущности и поля** — реальные имена из схемы БД: `Post.tags_array`, `TagAlias.alias_id`.
- **Константы** — UPPER_SNAKE_CASE (`МАКС_ИТЕРАЦИЙ`).

#### Структура функции

Каждая функция/процедура обязана иметь **шапку** с тремя блоками:

```pascal
ФУНКЦИЯ Имя(Параметры): ТипРезультата
// Предусловия:
//   что должно быть истинно до вызова
// Постусловия:
//   что гарантируется после успешного вызова
// Побочные эффекты:
//   запись в БД, события, очереди, кэш

НАЧАЛО
  ...
КОНЕЦ
```

### 11.4. Примеры

#### Пример 1: `VotePostAction`

```pascal
ФУНКЦИЯ VotePost(Пост: Post; Пользователь: User): РезультатГолосования
// Предусловия:
//   Пост.status = 'active'
//   Пользователь имеет разрешение 'posts.vote'
// Постусловия:
//   Создана запись в post_votes (уникальная по user_id + post_id)
//   Post.score пересчитан
//   Отправлено событие PostScoreChanged (с троттлингом 5 сек)
// Побочные эффекты:
//   Запись в post_votes, обновление posts, broadcast PostScoreChanged

НАЧАЛО
  ЕСЛИ Пост.автор_id = Пользователь.id ТОГДА
    ИСКЛЮЧЕНИЕ CannotVoteOwnPost("Нельзя голосовать за свой пост")
  КОНЕЦ_ЕСЛИ

  СуществующийГолос = НайтиPostVote(где: user_id = Пользователь.id
                                          И post_id = Пост.id)
  ЕСЛИ СуществующийГолос <> NULL ТОГДА
    ИСКЛЮЧЕНИЕ AlreadyVoted("Вы уже голосовали за этот пост")
  КОНЕЦ_ЕСЛИ

  ТРАНЗАКЦИЯ
    Создать(PostVote, {
      user_id: Пользователь.id,
      post_id: Пост.id,
      score: 1,
      created_at: Сейчас()
    })
    Пост.score = Пост.score + 1
    Сохранить(Пост)
  КОНЕЦ_ТРАНЗАКЦИИ

  ОтправитьСобытие(PostScoreChanged, {
    post_ulid: Пост.ulid,
    new_score: Пост.score
  })

  ВЕРНУТЬ Успех({new_score: Пост.score, can_vote_again: false})
КОНЕЦ
```

#### Пример 2: `TagResolverService.ApplyImplications`

```pascal
ФУНКЦИЯ ApplyImplications(Теги: массив<Tag>): массив<Tag>
// Транзитивное применение импликаций:
//   если A имплицирует B, а B имплицирует C — результат {A, B, C}
// Защита от циклов — max 10 итераций, лог при превышении
// Постусловия:
//   Возвращает расширенный массив тегов, включая все следствия

НАЧАЛО
  Результат = Копия(Теги)
  Изменения = Истина
  Итерация = 0
  МАКС_ИТЕРАЦИЙ = 10

  ПОКА Изменения = Истина И Итерация < МАКС_ИТЕРАЦИЙ ЦИКЛ
    Изменения = Ложь
    Итерация = Итерация + 1

    ДЛЯ КАЖДОГО Тег В Копия(Результат) ЦИКЛ
      Импликации = НайтиTagImplications(где: predicate_id = Тег.id
                                              И is_pending = Ложь)

      ДЛЯ КАЖДОГО Импликация В Импликации ЦИКЛ
        ЕСЛИ НЕ Содержит(Результат, Импликация.consequent_id) ТОГДА
          Добавить(Результат, Импликация.consequent)
          Изменения = Истина
        КОНЕЦ_ЕСЛИ
      КОНЕЦ_ЦИКЛА
    КОНЕЦ_ЦИКЛА
  КОНЕЦ_ЦИКЛА

  ЕСЛИ Итерация >= МАКС_ИТЕРАЦИЙ ТОГДА
    ЗаписатьВЛОГ("WARNING", "Возможен цикл импликаций", Теги)
  КОНЕЦ_ЕСЛИ

  ВЕРНУТЬ Результат
КОНЕЦ
```

#### Пример 3: `GeometryService.ValidateGeometry`

```pascal
ФУНКЦИЯ ValidateGeometry(Геометрия: jsonb; Тип: string): bool
// Предусловия: Тип ∈ {'rectangle', 'point', 'polygon', 'link'}
// Постусловия: Возвращает true, если геометрия валидна для типа
// Координаты нормализованы: 0..1 от размеров изображения

НАЧАЛО
  ЕСЛИ Геометрия = NULL ТОГДА ВЕРНУТЬ Ложь

  ПО_ТИПУ Тип:
    'rectangle':
      ТребуемыеПоля = ['x', 'y', 'w', 'h']
      ЕСЛИ НЕ ВсеПоляЕсть(Геометрия, ТребуемыеПоля) ТОГДА ВЕРНУТЬ Ложь
      ДЛЯ КАЖДОГО поле В ТребуемыеПоля ЦИКЛ
        ЕСЛИ Геометрия[поле] < 0 ИЛИ Геометрия[поле] > 1 ТОГДА ВЕРНУТЬ Ложь
      КОНЕЦ_ЦИКЛА
      ЕСЛИ Геометрия.x + Геометрия.w > 1 ТОГДА ВЕРНУТЬ Ложь
      ЕСЛИ Геометрия.y + Геометрия.h > 1 ТОГДА ВЕРНУТЬ Ложь

    'point':
      ЕСЛИ НЕ ВсеПоляЕсть(Геометрия, ['x', 'y']) ТОГДА ВЕРНУТЬ Ложь

    'polygon':
      ЕСЛИ НЕ ЕстьПоле(Геометрия, 'points') ТОГДА ВЕРНУТЬ Ложь
      ЕСЛИ Длина(Геометрия.points) < 3 ТОГДА ВЕРНУТЬ Ложь
      ДЛЯ КАЖДОГО точка В Геометрия.points ЦИКЛ
        ЕСЛИ Длина(точка) <> 2 ТОГДА ВЕРНУТЬ Ложь
      КОНЕЦ_ЦИКЛА

    'link':
      ЕСЛИ НЕ ВсеПоляЕсть(Геометрия, ['from', 'to']) ТОГДА ВЕРНУТЬ Ложь

    ИНАЧЕ:
      ВЕРНУТЬ Ложь
  КОНЕЦ_ПО_ТИПУ

  ВЕРНУТЬ Истина
КОНЕЦ
```

#### Пример 4: `ImageService.Process` (в терминах Intervention Image)

```pascal
ФУНКЦИЯ Process(Файл: UploadedFile): ImageData
// Предусловия:
//   Файл — валидное изображение (JPG/PNG/GIF/WebP/AVIF/HEIC)
// Постусловия:
//   Возвращает ImageData с метаданными (размеры, MD5, CRC32, MIME)
//   Файл прочитан через Intervention Image (драйвер Imagick)

НАЧАЛО
  // 1. Проверка реального MIME через finfo + magic bytes
  МИМЕ = Вызвать Fileinfo.GetMimeType(Файл.path)
  ЕСЛИ НЕ МИМЕ НачинаетсяСКлючом "image/" ТОГДА
    ИСКЛЮЧЕНИЕ InvalidMediaFile("Файл не является изображением")
  КОНЕЦ_ЕСЛИ

  // 2. Декодирование через Intervention Image (драйвер Imagick)
  Изображение = InterventionImage.Decode(Файл.path, {
    decodeAnimation: Истина,
    autoOrientation: Истина
  })
  ЕСЛИ Изображение = NULL ТОГДА
    ИСКЛЮЧЕНИЕ InvalidMediaFile("Не удалось прочитать изображение")
  КОНЕЦ_ЕСЛИ

  // 3. Расчёт метаданных
  МД5 = РассчитатьMD5(Файл.path)
  CRC32 = РассчитатьCRC32(Файл.path)
  Ширина = Изображение.Width
  Высота = Изображение.Height
  Расширение = ОпределитьРасширение(МИМЕ)
  Размер = Файл.size
  КоличествоКадров = Изображение.Animation.Count // для GIF/WebP
  EXIF = Вызвать Exif.Читать(Файл.path) // опционально

  ВЕРНУТЬ ImageData({
    md5: МД5,
    crc32: CRC32,
    width: Ширина,
    height: Высота,
    file_ext: Расширение,
    file_size: Размер,
    mime: МИМЕ,
    frames_count: КоличествоКадров,
    exif: EXIF
  })
КОНЕЦ
```

#### Пример 5: `CreatePostAction`

```pascal
ФУНКЦИЯ CreatePost(Пользователь: User; Файл: UploadedFile; Данные: array): Post
// Предусловия:
//   Пользователь имеет разрешение 'posts.create'
//   Файл — валидное медиа (изображение / анимация / видео)
//   Файл не превышает лимит загрузки для роли пользователя
// Постусловия:
//   Создан Post со статусом 'pending'
//   Созданы PostFile (original) + MD5-дедупликация
//   Теги применены (resolve + implications)
//   Поставлен ProcessUploadedPostJob / ProcessUploadedVideoJob
// Побочные эффекты:
//   Запись в posts, post_files, post_tag, post_tag_histories
//   Очередь → ProcessUploadedPostJob (изображение) или ProcessUploadedVideoJob (видео)
//   Событие PostUploaded

НАЧАЛО
  // 1. Определение типа медиа по MIME
  МИМЕ = Вызвать Fileinfo.GetMimeType(Файл.path)
  ЭтоВидео = МИМЕ НачинаетсяСКлючом "video/"

  // 2. Обработка через соответствующий сервис
  ЕСЛИ ЭтоВидео ТОГДА
    Метаданные = Вызвать VideoService.Process(Файл)
  ИНАЧЕ
    Метаданные = Вызвать ImageService.Process(Файл)
  КОНЕЦ_ЕСЛИ

  // 3. Дедупликация по MD5
  СуществующийПост = НайтиPost(где: md5 = Метаданные.md5)
  ЕСЛИ СуществующийПост <> NULL ТОГДА
    ИСКЛЮЧЕНИЕ DuplicatePost(
      "Пост с таким файлом уже существует",
      existing_ulid: СуществующийПост.ulid
    )
  КОНЕЦ_ЕСЛИ

  // 4. Транзакция
  ТРАНЗАКЦИЯ
    Пост = Создать(Post, {
      ulid: НовыйULID(),
      user_id: Пользователь.id,
      source: Данные.source,
      md5: Метаданные.md5,
      file_ext: Метаданные.file_ext,
      file_size: Метаданные.file_size,
      width: Метаданные.width,
      height: Метаданные.height,
      rating: Данные.rating,
      status: 'pending',
      tags_string: '',
      tags_array: []
    })

    ПутьОригинала = Вызвать MediaStorage.SaveOriginal(Файл, Метаданные.md5)
    Создать(PostFile, {
      post_id: Пост.id,
      type: 'original',
      disk: 'media',
      path: ПутьОригинала,
      width: Метаданные.width,
      height: Метаданные.height,
      size: Метаданные.file_size,
      crc32: Метаданные.crc32
    })

    Вызвать UpdatePostTagsAction(Пост, Данные.tags, Пользователь)
  КОНЕЦ_ТРАНЗАКЦИИ

  // 5. Побочные эффекты
  ЕСЛИ ЭтоВидео ТОГДА
    ПоставитьВОчередь(ProcessUploadedVideoJob, {post_id: Пост.id}, очередь: 'video')
  ИНАЧЕ
    ПоставитьВОчередь(ProcessUploadedPostJob, {post_id: Пост.id}, очередь: 'images')
  КОНЕЦ_ЕСЛИ

  ОтправитьСобытие(PostUploaded, {
    post_ulid: Пост.ulid,
    user_id: Пользователь.id
  })

  ВЕРНУТЬ Пост
КОНЕЦ
```

### 11.5. Workflow: вопросы и отклонения

```
1. AI пишет псевдокод в docs/pseudocode/{Module}/{ActionName}.md
   + заготовку Action/Service с // TODO
   ↓
2. Разработчик читает
   ├─ Понятно и реалистично → реализует
   ├─ Непонятно → задаёт вопрос AI (в PR / issue)
   │     ↓ AI уточняет псевдокод
   ├─ Нереализуемо в PHP/Laravel так, как описано → AI адаптирует
   │
3. Разработчик реализует + пишет тесты
   ↓
4. Отклонения от псевдокода:
   ├─ Программист документирует в PR (комментарий «отклонились: причина»)
   ├─ Обновляет псевдокод в docs/pseudocode/
   └─ AI подтверждает (или предлагает скорректировать)
```

**Правила workflow:**

1. **Псевдокод — рекомендация, не контракт.** Разработчик может отклониться по техническим причинам.
2. **Отклонения документируются.** В PR — комментарий с причиной. В `docs/pseudocode/` — обновлённый псевдокод с пометкой `// ОТКЛОНЕНИЕ: причина`.
3. **Вопросы — норма.** AI не «знает всё». Если алгоритм нереализуем в рамках Laravel — AI признаёт и адаптирует.
4. **Псевдокод обновляется вместе с кодом.** При изменении логики — обновить псевдокод в том же PR.
5. **Псевдокод не дублирует тесты.** Тесты — отдельно, на реальном PHP.

### 11.6. Хранение

```
docs/
└── pseudocode/
    ├── Posts/
    │   ├── VotePostAction.md
    │   ├── CreatePostAction.md
    │   └── UpdatePostTagsAction.md
    ├── Tags/
    │   ├── TagResolverService.md
    │   ├── ApproveTagAliasAction.md
    │   └── MassEditTagsAction.md
    ├── Moderation/
    │   ├── FlagPostAction.md
    │   ├── ResolveFlagAction.md
    │   └── BanUserAction.md
    ├── Notes/
    │   ├── SaveNoteAction.md
    │   └── GeometryService.md
    ├── Artists/
    │   ├── MergeArtistsAction.md
    │   └── UrlNormalizerService.md
    ├── Media/
    │   ├── ImageService.md
    │   └── VideoService.md
    └── Analytics/
        └── AggregateDailyAnalyticsJob.md
```

**Связь с кодом:** в шапке файла `app/Actions/{Module}/{ActionName}.php` — комментарий:

```php
/**
 * @see docs/pseudocode/Posts/VotePostAction.md
 */
class VotePostAction { ... }
```

---

## 12. Приёмка ТЗ (общая)

- [ ] Все чек-боксы в `TZ_AI.md` и `TZ_DEVELOPER.md` выполнены
- [ ] Покрытие тестами ≥ 80%
- [ ] CI зелёный (Pint, Pest, TypeScript check, build)
- [ ] Staging-деплой прошёл E2E-тесты
- [ ] Нагрузочные тесты в норме (Фаза 10)
- [ ] Документация (API JSON:API, deploy, ADR, props-contract, pseudocode) актуальна
- [ ] Security-чек-лист пройден (OWASP Top 10)
- [ ] Все страницы покрыты `assertInertia`-тестами с проверкой ключей props
- [ ] `tsc --noEmit` проходит без ошибок
- [ ] `docs/props-contract.md` актуален
- [ ] Все нетривиальные операции делегированы в Actions/Services
- [ ] Методы контроллеров ≤ 15 строк
- [ ] Actions/Services не принимают `Request`, не возвращают `Response`
- [ ] Feature-тесты Actions/Services покрывают бизнес-правила (без HTTP)
- [ ] Feature-тесты контроллеров покрывают только HTTP-уровень
- [ ] Нет `DB::transaction()` / `broadcast()` / `Cache::forget()` в контроллерах
- [ ] Для всех задач из списка `TZ_AI.md` 0.5 создан псевдокод в `docs/pseudocode/`
- [ ] Псевдокод синхронизирован с реализацией (отклонения задокументированы)
- [ ] Связь «код → псевдокод» через `@see` комментарий в шапке Action/Service
- [ ] Все медиа-зависимости установлены и проверены (чек-лист 1.4.6)
- [ ] `ImageService` работает через `intervention/image` (драйвер `Imagick`), не через GD
- [ ] `VideoService` работает через `pbmedia/laravel-ffmpeg` в очереди, не синхронно
- [ ] Анимированные GIF/WebP читаются с `decodeAnimation: true`, кадры извлекаются в `post_frames`
- [ ] MIME-тип определяется через `finfo_file` + magic bytes, не только по расширению
