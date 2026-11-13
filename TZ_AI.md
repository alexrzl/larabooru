# ТЗ для нейросети — монотонные задачи
## Проект: Имиджборд (Laravel 13 + Svelte 5 + Inertia 3 + PostgreSQL)

> Этот документ описывает задачи, которые выполняет нейросеть.
> Задачи — атомарные, без архитектурных решений, с чёткими критериями приёмки.
> Сложная логика (обработка медиа, real-time, RBAC-политики, безопасность) — в `TZ_DEVELOPER.md`.

**Стек зафиксирован:** Laravel 13.x (PHP 8.3+), PostgreSQL 16+, Svelte 5, Inertia.js 3, TypeScript. Все поля, типы, индексы и запросы — строго под PostgreSQL (`jsonb`, `text[]`, `tsvector`, GIN/BRIN).

**Медиа-стек зафиксирован:** `intervention/image` (драйвер `Imagick`) + `pbmedia/laravel-ffmpeg` для видео. Системные зависимости — `imagemagick`, `ffmpeg`. Полный список — `TZ_DEVELOPER.md`, раздел 1.4.

---

## 0. Принципы и соглашения

### 0.1. Правила работы
- Каждая задача — отдельный коммит или PR.
- Перед началом — прочитать соответствующий раздел `TZ_DEVELOPER.md`.
- Не изобретать бизнес-логику — если задача требует решения, которого нет в ТЗ, — остановиться и запросить уточнение.
- Стиль кода — Laravel Pint (`preset: laravel`), для фронта — Prettier.
- Тесты обязательны для каждой модели и контроллера.

### 0.2. Соглашения
| Сущность             | Правило                                                                                                     |
|----------------------|-------------------------------------------------------------------------------------------------------------|
| Модели Eloquent      | Единственное число, StudlyCase: `Post`, `TagAlias`, `PostFile`                                              |
| Таблицы              | Множественное число, snake_case: `posts`, `tag_aliases`, `post_files`                                       |
| Связующие таблицы    | Алфавитный порядок: `post_tag`, `pool_post`                                                                 |
| Публичные ID         | ULID (`char(26)`) для всех «внешних» сущностей                                                              |
| Внутренние ID        | `bigIncrements` / `bigserial`                                                                               |
| Маршруты API         | `/api/v1/{resource}` — kebab-case, множественное число                                                      |
| Inertia-страницы     | `resources/js/pages/{Module}/{Page}.svelte`                                                                 |
| Svelte-компоненты    | `resources/js/components/{Category}/{Name}.svelte`                                                          |
| Тексты в интерфейсе  | Только через `$t('key.path')`, без хардкода                                                                 |
| JSON-поля            | Только `jsonb` (не `json`) — для возможности GIN-индексов                                                   |
| Массивы              | Только нативный `text[]` PostgreSQL                                                                         |
| Полнотекстовый поиск | Только `tsvector` + GIN-индекс                                                                              |
| Миграции             | Отдельный файл на таблицу, порядок — с учётом FK                                                            |
| PHP-атрибуты         | Использовать `#[Fillable]`, `#[Hidden]`, `#[Middleware]`, `#[Authorize]` вместо старых свойств (Laravel 13) |
| TypeScript           | Все Svelte-компоненты и страницы — с типами (Inertia 3 starter kit)                                         |
| Медиа-библиотеки     | Только `intervention/image` + `pbmedia/laravel-ffmpeg`. Никаких «своих» реализаций                          |

### 0.3. Inertia props contract

Props передаются из контроллера в Svelte-страницу через `Inertia::render($component, $props)`.
Чтобы обе стороны (PHP и Svelte) не разъезжались, действуют правила:

1. **Единый источник правды** — файл `docs/props-contract.md` (создаётся разработчиком на Фазе 0). В нём описаны структуры props для ключевых страниц (см. `TZ_DEVELOPER.md`, раздел 10).
2. **AI обязан использовать интерфейс из контракта** для страниц, которые там перечислены. Создавать «свои» props запрещено.
3. **Для страниц, которых нет в контракте** — AI определяет `interface Props` сам, по аналогии с `*Resource` (Фаза 5).
4. **Каждая Svelte-страница** начинается с `interface Props` и `let { ... }: Props = $props();` (Svelte 5 runes).
5. **Контроллер передаёт ровно те ключи**, что указаны в `interface Props`. Лишние ключи не добавляются «на будущее» — только через обновление контракта.
6. **Feature-тест `assertInertia`** для каждой страницы — проверяет `component()` + `hasAll([...])` для ключей. Тест — часть приёмки (Фаза 10).
7. **Props — обычные `JsonResource`** (не JSON:API), чтобы их можно было переиспользовать между Inertia и API v1.
8. **Глобальные props** (`auth`, `flash`) — через `HandleInertiaRequests`, не дублируются в контроллерах.

### 0.4. Thin Controllers / Fat Services

Принцип: **контроллер только принимает HTTP-запрос, вызывает один сервис (Action/Service) и возвращает ответ**. Вся бизнес-логика — в `app/Actions/` и `app/Services/` (детали — в `TZ_DEVELOPER.md`, раздел 1.3).

#### Правила для AI

1. **Контроллер не содержит бизнес-логики.** Только: `authorize` → `$action->execute(...)` → `redirect` / `Inertia::render(...)` / `Resource::make(...)`.
2. **Если сервиса ещё нет** — AI создаёт заготовку `Action` или `Service` с правильной сигнатурой (входные параметры, тип возврата) и комментарием `// TODO: реализация разработчиком`. В контроллере — вызов этой заготовки.
3. **Исключение — тривиальный CRUD.** Для простых `index`/`show` (теги, художники, пулы, форум) допустимо напрямую использовать Eloquent через `scope` на модели, без отдельного сервиса. Сложные запросы — только через `Service`.
4. **Размер метода контроллера — не более 15 строк** (без пустых и закрывающих скобок). Если больше — вынести в сервис.
5. **Не делать в контроллере:**
   - ❌ `DB::transaction()` — это внутри сервиса/action
   - ❌ Множественные `->save()` / `->update()` подряд
   - ❌ `broadcast(...)` — события отправляются из сервиса
   - ❌ `Cache::forget()` — инвалидация через события/observers
   - ❌ Работа с файлами / Imagick / FFmpeg
   - ❌ `if/else` бизнес-правил («если score > 5, то...»)
6. **Feature-тест контроллера** — фокус на HTTP-уровне (валидация, авторизация, формат ответа). Бизнес-правила тестируются в Action/Service (их тесты — забота разработчика).

#### Структура директорий, которую создаёт AI

```
app/
├── Actions/
│   ├── Posts/
│   │   ├── VotePostAction.php          # заготовка + TODO + @see docs/pseudocode/
│   │   └── ...
│   ├── Moderation/
│   ├── Tags/
│   └── ...
├── Services/
│   ├── ImageProcessing/ImageService.php    # заготовка + TODO
│   ├── Search/PostSearchService.php        # заготовка + TODO
│   └── ...
```

AI создаёт файлы, регистрирует сигнатуры, но **не пишет тело** — только `throw new \LogicException('TODO: реализация разработчиком');`.

#### Пример: как AI пишет контроллер

```php
// ✅ Правильно — тонкий контроллер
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

```php
// ❌ Неправильно — Fat Controller (AI так не пишет)
public function store(Request $request)
{
    $validated = $request->validate([...]);
    $file = $request->file('image');
    $md5 = md5_file($file->getRealPath());
    if (Post::where('md5', $md5)->exists()) {
        return back()->withErrors(['image' => 'Duplicate']);
    }
    // ... 50 строк бизнес-логики
}
```

### 0.5. Structured pseudocode for Actions/Services

Для задач из Фазы 8, которые являются нетривиальной бизнес-логикой (голосование, резолв тегов, импликации, геометрия заметок, модерация, слияние художников, обработка медиа), AI дополнительно к заготовке Action/Service создаёт **структурированный псевдокод** в стиле Pascal.

#### Правила для AI

1. **Псевдокод — не код, а спецификация логики.** AI не пишет рабочий PHP в псевдокоде — только алгоритм в терминах проекта.
2. **Формат и соглашения** — раздел 11 `TZ_DEVELOPER.md` (русские ключевые слова `ФУНКЦИЯ`, `ЕСЛИ`, `ЦИКЛ`, `ТРАНЗАКЦИЯ`, реальные имена сущностей из схемы БД, блоки предусловий/постусловий/побочных эффектов).
3. **Хранение** — `docs/pseudocode/{Module}/{ActionName}.md`. Рядом с файлом Action/Service в `app/Actions/` или `app/Services/`.
4. **Псевдокод и заготовка кода — в одном PR.** Заготовка (`// TODO: реализация разработчиком`) + псевдокод в `docs/pseudocode/` связаны ссылкой `@see` в комментарии.
5. **Псевдокод — рекомендация, не контракт.** Разработчик может отклониться по техническим причинам; отклонение документируется (раздел 11.5 `TZ_DEVELOPER.md`). AI обновляет псевдокод по итогам обсуждения.
6. **Для инфраструктурных задач, CRUD и UI псевдокод не пишется** — только для алгоритмической логики (см. 11.2 `TZ_DEVELOPER.md`).
7. **Для медиа-задач** (`ImageService`, `CreatePostAction` — извлечение метаданных, генерация превью) псевдокод пишется в терминах `Intervention Image` v4 (методы `decode`, `decodePath`, `cover`, `encodeUsingFormat(Format::WEBP)`, `sliceAnimation`) и `Laravel FFMpeg` (`FFMpeg::fromDisk`, `exportFrame`, `getFrameFromSeconds`). Точные вызовы библиотек — в `TZ_DEVELOPER.md` 1.4.

#### Список задач, для которых AI пишет псевдокод

- `VotePostAction` — голосование и скоринг
- `CreatePostAction` — загрузка поста (файл + теги + история + очередь + broadcast)
- `UpdatePostTagsAction` — резолв тегов (алиасы + импликации + история)
- `TagResolverService` — `resolve`, `applyImplications`, `normalizeName`
- `ApproveTagAliasAction`, `ApproveTagImplicationAction` — модерация алиасов/импликаций
- `MassEditTagsAction` — массовое редактирование
- `SaveNoteAction` — сохранение заметки + версионирование
- `GeometryService` — `validate`, `normalize` для rectangle/point/polygon/link
- `FlagPostAction`, `ResolveFlagAction` — флаги и модерация
- `BanUserAction`, `BanIpAction` — баны
- `MergeArtistsAction` — слияние художников
- `UrlNormalizerService` — нормализация URL художников
- `RecomputeRelatedTagsJob` — пересчёт связанных тегов
- `RecomputeAllCountersJob` — ночной пересчёт счётчиков
- `AggregateDailyAnalyticsJob` — агрегация аналитики
- `AutoFlagPostJob` — автоправила флагов
- `ImageService` — `process`, `generatePreview`, `generateSample`, `extractFrames` (в терминах `intervention/image`)
- `VideoService` — `process`, `generateThumbnail`, `transcodeToWebm` (в терминах `pbmedia/laravel-ffmpeg`)

---

## ФАЗА 1. Инициализация проекта (Laravel 13 + Svelte 5)

### 1.1. Установка и каркас
- [ ] Установить Laravel 13 через официальный installer (`laravel new`) и выбрать **Svelte starter kit**
  - Включает: Svelte 5, Inertia 3, TypeScript, TailwindCSS 4, shadcn-svelte, Fortify, Wayfinder
- [ ] Проверить, что starter kit содержит `resources/js/pages/`, `resources/js/components/`, `resources/js/layouts/`
- [ ] Удалить неиспользуемые демо-страницы и компоненты starter kit
- [ ] Создать layout `resources/js/layouts/AppLayout.svelte` (шапка, контент, футер)
- [ ] Создать тестовую Inertia-страницу `pages/Dashboard.svelte`
- [ ] Проверить рендеринг Svelte через Inertia на `/`
- [ ] Убедиться, что `composer run dev` (из starter kit) запускает Vite + PHP-сервер

**Приёмка:** `/` рендерит Svelte-компонент через Inertia; `npm run dev` и `npm run build` работают; TypeScript компилируется без ошибок.

### 1.2. Базовая инфраструктура
- [ ] Создать `.env.example` с параметрами PostgreSQL, Redis и медиа-стека
- [ ] Создать `docker-compose.yml` (app, **postgres:16**, redis:7 — по инструкции разработчика)
- [ ] Настроить `config/database.php` для PostgreSQL (pgsql-драйвер)
- [ ] Настроить `config/broadcasting.php` (Reverb — заглушка)
- [ ] Настроить `config/filesystems.php`: диск `media` (`storage/app/media`)
- [ ] Создать директории `storage/app/media/{originals,previews,samples,frames}`
- [ ] Установить `spatie/laravel-permission` (`^8.3`) и опубликовать конфиг
- [ ] Установить `laravel/horizon` (`^5.48`) — на Windows нужны заглушки `ext-posix`/`ext-pcntl` в `composer.json` (`config.platform`), сам Horizon работает только в Linux/Docker
- [ ] Установить `laravel/reverb` (`^1.11`)
- [ ] Установить `laravel/sanctum` (`^4.3`)
- [ ] Убедиться, что `laravel/fortify` (`^1.38`) уже включён starter kit’ом
- [ ] Обновить `composer.json`: `laravel/framework: ^13.0`, `laravel/tinker: ^3.0`, `pestphp/pest: ^5.0` (PHPUnit 13 ставится как зависимость Pest — отдельной строкой не требуется)
- [ ] **Установить медиа-зависимости** (см. `TZ_DEVELOPER.md` 1.4):
  - [ ] Системные: `imagemagick`, `ffmpeg`, `libvips`, PHP-расширения `imagick`, `exif`, `fileinfo`, `mbstring` (через Dockerfile — по инструкции разработчика)
  - [ ] Composer: `intervention/image:^4.0`, `intervention/image-laravel:^4.0`, `pbmedia/laravel-ffmpeg:^8.0`, `spatie/laravel-medialibrary:^11.0` (обязательно — ADR-0007)
  - [ ] Опубликовать `config/intervention-image.php` (драйвер `Imagick`, `decodeAnimation: true`)
  - [ ] Опубликовать `config/laravel-ffmpeg.php` (пути к `ffmpeg`/`ffprobe`)
  - [ ] Опубликовать `config/media-library.php` и выполнить миграции пакета (таблица `media`); границы с `post_files` — по ADR-0007
  - [ ] Прописать в `.env`: `IMAGE_DRIVER=imagick`, `FFMPEG_PATH`, `FFPROBE_PATH`, `MEDIA_*`

**Приёмка:** `php artisan migrate` создаёт стандартные таблицы Laravel + spatie + sanctum в PostgreSQL. `docker compose up` поднимает окружение. Чек-лист 1.4.6 `TZ_DEVELOPER.md` — все пункты зелёные.

### 1.3. Локализация (каркас)
- [ ] Создать `lang/ru/` и `lang/en/`
- [ ] Создать `lang/ru/common.php`, `lang/ru/validation.php` (из `en`), `lang/ru/auth.php`
- [ ] Настроить `config/app.php`: `locale = 'ru'`, `fallback_locale = 'en'`
- [ ] Создать `app/Http/Middleware/SetLocale.php` (заготовка)
- [ ] Зарегистрировать middleware в `bootstrap/app.php` (Laravel 13: без Kernel, всё в `bootstrap/app.php`)
- [ ] Создать `resources/js/stores/locale.ts` (Svelte-стор с типами)
- [ ] Создать `resources/js/composables/useT.ts` (функция `$t(key)`, fallback на ключ)
- [ ] Передать `locale` и `translations` через Inertia shared props (`HandleInertiaRequests`)

**Приёмка:** в Svelte-компоненте доступен `$t('common.welcome')`, возвращает значение из `lang/ru/common.php`.

---

## ФАЗА 2. Миграции БД (PostgreSQL)

> Создаются строго по схеме из `TZ_DEVELOPER.md`, раздел 4.
> Каждая таблица — отдельная миграция. Порядок — с учётом внешних ключей.
> Все индексы (GIN, BRIN, btree) создаются в той же миграции, что и таблица.

### 2.1. Пользователи и доступ
- [ ] `users` (расширенная: `name`, `email`, `password`, `locale`, `last_logged_in_at`, timestamps)
- [ ] `user_profiles` (`user_id`, `avatar_path`, `bio`)
- [ ] `user_settings` (`user_id`, `per_page`, `default_image_size`, `show_samples`, `hide_ads`, `receive_dmails`, `comment_filter`)
- [ ] `user_blacklisted_tags` (`id`, `user_id`, `tags`)
- [ ] `tag_subscriptions` (`id`, `ulid`, `user_id`, `name`, `tag_query`, `cached_post_ids` jsonb, `is_visible_on_profile`)
- [ ] `ip_logs` (`id`, `user_id`, `ip_addr`, `created_at`)
- [ ] `bans` (`id`, `user_id`, `reason`, `expires_at`, `banned_by`, `created_at`)
- [ ] `ip_bans` (`id`, `ip_addr`, `reason`, `expires_at`, `banned_by`, `created_at`)
- [ ] `user_records` (`id`, `user_id`, `reported_by`, `is_positive`, `body`, `created_at`)
- [ ] Добавить поля для Passkeys, если решено на Фазе 0 (таблица `passkeys` из Fortify)

### 2.2. Посты и медиа
- [ ] `posts` (см. схему в `TZ_DEVELOPER.md`, раздел 4.2)
  - [ ] Поле `tags_array text[]` (нативный массив)
  - [ ] Поле `search_vector tsvector`
  - [ ] Поле `tags_string text`
  - [ ] GIN-индексы на `tags_array` и `search_vector`
- [ ] `post_files` (`id`, `post_id`, `type`, `disk`, `path`, `width`, `height`, `size`, `crc32`, `metadata` jsonb)
- [ ] `post_votes` (`id`, `user_id`, `post_id`, `score`, timestamps, unique(user_id, post_id))
- [ ] `favorites` (`id`, `user_id`, `post_id`, `created_at`, unique(user_id, post_id))
- [ ] `post_frames` (`id`, `post_id`, `frame_index`, `is_active`, `file_path`, `width`, `height`)
- [ ] `post_tag_histories` (`id`, `post_id`, `user_id`, `tags_before text[]`, `tags_after text[]`, `created_at`)
- [ ] `flagged_post_details` (`id`, `post_id`, `user_id`, `reason`, `is_resolved`, `resolved_by`, `resolved_at`)

### 2.3. Теги
- [ ] `tags` (`id`, `name` unique, `slug` unique, `category`, `post_count`, `safe_post_count`, `cached_related` jsonb, `cached_related_expires_at`, `is_ambiguous`, `search_vector` tsvector)
  - [ ] GIN-индекс на `search_vector`
- [ ] `post_tag` (связующая: `post_id`, `tag_id`, PK на пару, индексы на оба)
- [ ] `tag_aliases` (`id`, `name`, `alias_id`, `is_pending`, `creator_id`, `reason`, `created_at`)
- [ ] `tag_implications` (`id`, `predicate_id`, `consequent_id`, `is_pending`, `creator_id`, `reason`, `created_at`)

### 2.4. Художники
- [ ] `artists` (`id`, `ulid`, `name`, `alias_id`, `group_id`, `updater_id`, timestamps)
- [ ] `artist_urls` (`id`, `artist_id`, `url`, `normalized_url`)

### 2.5. Комментарии и форум
- [ ] `comments` (`id`, `ulid`, `post_id`, `user_id`, `body`, `ip_addr`, `is_spam`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`
- [ ] `comment_fragments` (`id`, `comment_id`, `source_lang`, `target_lang`, `body`)
- [ ] `forum_topics` (`id`, `ulid`, `title`, `creator_id`, `is_sticky`, `is_locked`, `response_count`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`
- [ ] `forum_posts` (`id`, `ulid`, `topic_id`, `parent_id`, `creator_id`, `body`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`

### 2.6. Пулы
- [ ] `pools` (`id`, `ulid`, `name`, `description`, `user_id`, `is_public`, `post_count`, `search_vector` tsvector, timestamps)
  - [ ] GIN-индекс на `search_vector`
- [ ] `pool_post` (`id`, `pool_id`, `post_id`, `sequence`, unique(pool_id, post_id))

### 2.7. Заметки
- [ ] `notes` (`id`, `ulid`, `post_id`, `user_id`, `version`, `is_active`, `type`, `geometry` jsonb, `body`, `search_vector` tsvector, timestamps)
  - [ ] GIN-индекс на `geometry` (jsonb_path_ops)
  - [ ] GIN-индекс на `search_vector`
- [ ] `note_versions` (`id`, `note_id`, `version`, `user_id`, `geometry` jsonb, `body`, `ip_addr`, `created_at`)

### 2.8. DMail
- [ ] `dmail_threads` (`id`, `ulid`, `subject`, `creator_id`, `created_at`)
- [ ] `dmails` (`id`, `ulid`, `thread_id`, `from_id`, `to_id`, `body`, `has_seen`, `created_at`)

### 2.9. Модерация
- [ ] `moderation_actions` (`id`, `actor_id`, `action`, `subject_type`, `subject_id`, `reason`, `metadata` jsonb, `created_at`)

### 2.10. Задачи
- [ ] `job_tasks` (`id`, `ulid`, `user_id`, `type`, `status`, `progress`, `data` jsonb, `error_message`, timestamps)

### 2.11. Аналитика
- [ ] `analytics_events` (`id`, `event_type`, `user_id`, `session_hash`, `subject_type`, `subject_id`, `properties` jsonb, `ip_hash`, `created_at`)
  - [ ] BRIN-индекс на `created_at`
- [ ] `analytics_daily_aggregates` (`id`, `date`, `metric`, `dimension`, `value`, unique(date, metric, dimension))

### 2.12. История
- [ ] `histories` (`id`, `user_id`, `group_by_id`, `group_by_table`, `aux` jsonb, `created_at`)
- [ ] `history_changes` (`id`, `history_id`, `column_name`, `remote_id`, `table_name`, `value`, `previous_id`, `value_array` jsonb)

### 2.13. Триггеры и функции PostgreSQL (заготовки)
- [ ] Функция `update_post_search_vector()` — обновление `search_vector` из `tags_string` + `source` (заполнит разработчик, миграция создаёт заглушку)
- [ ] Триггер `posts_search_vector_trigger` (заготовка)
- [ ] Триггер `comments_search_vector_trigger` (заготовка)
- [ ] Триггер `forum_posts_search_vector_trigger` (заготовка)
- [ ] Аналогичные триггеры для `tags`, `pools`, `notes`

**Приёмка фазы 2:** `php artisan migrate:fresh` проходит без ошибок. `\d+ posts` в psql показывает `tags_array text[]`, `search_vector tsvector` и GIN-индексы. `\di` перечисляет все индексы.

---

## ФАЗА 3. Eloquent-модели (Laravel 13: PHP-атрибуты)

> Для каждой модели: `$fillable`, `$casts` (jsonb → array, tsvector → не кастить), ULID-трейт, связи, скоупы.
> **Использовать PHP-атрибуты Laravel 13** там, где это уместно: `#[Fillable([...])]`, `#[Hidden([...])]`, `#[Table('...')]` вместо свойств.

- [ ] `User` (profile, settings, posts, comments, favorites, dmail, roles)
- [ ] `UserProfile`, `UserSetting`, `UserBlacklistedTag`, `TagSubscription`
- [ ] `IpLog`, `Ban`, `IpBan`, `UserRecord`
- [ ] `Post` (user, files, votes, favorites, tags, comments, notes, parent, children, pools, flaggedDetails; scopes: `active`, `flagged`, `pending`)
- [ ] `PostFile`, `PostVote`, `Favorite`, `PostFrame`, `PostTagHistory`, `FlaggedPostDetail`
- [ ] `Tag` (posts; scopes: `byCategory`, `search`)
- [ ] `TagAlias`, `TagImplication`
- [ ] `Artist`, `ArtistUrl`
- [ ] `Comment`, `CommentFragment`
- [ ] `ForumTopic`, `ForumPost`
- [ ] `Pool`
- [ ] `Note`, `NoteVersion`
- [ ] `Dmail`, `DmailThread`
- [ ] `ModerationAction`
- [ ] `JobTask`
- [ ] `AnalyticsEvent`, `AnalyticsDailyAggregate`
- [ ] `History`, `HistoryChange`

> **`PostFile`** — тип `type` (original|preview|sample|frame) отражает артефакты, сгенерированные медиа-стеком (1.4). Для видео `sample` — WebM-транскод, `preview` — кадр-обложка. Для анимаций `frame` — кадры из `sliceAnimation`.

**Приёмка фазы 3:** для каждой модели — Pest-тест на создание через factory + проверку связей.

---

## ФАЗА 4. Factories и Seeders

### 4.1. Factories
- [ ] `UserFactory`, `UserProfileFactory`, `UserSettingFactory`
- [ ] `PostFactory` (состояния `withFiles`, `withTags`, `flagged`, `withVideo`)
- [ ] `PostFileFactory`
- [ ] `TagFactory` (по категориям), `TagAliasFactory`, `TagImplicationFactory`
- [ ] `ArtistFactory`
- [ ] `CommentFactory`
- [ ] `ForumTopicFactory`, `ForumPostFactory`
- [ ] `PoolFactory`
- [ ] `NoteFactory`
- [ ] `DmailFactory`, `DmailThreadFactory`
- [ ] `JobTaskFactory`
- [ ] `AnalyticsEventFactory`

### 4.2. Seeders
- [ ] `RoleAndPermissionSeeder` (роли: guest, user, moderator, admin + разрешения — по `TZ_DEVELOPER.md`, раздел 5.2)
- [ ] `TagCategorySeeder` (обязательные категории: general, artist, copyright, character, meta)
- [ ] `TestDataSeeder` (dev: 10 пользователей, 50 постов, 20 тегов, 5 пулов)

**Приёмка фазы 4:** `php artisan db:seed --class=TestDataSeeder` наполняет БД; factories используются в тестах без ошибок.

---

## ФАЗА 5. API Resources и FormRequests

### 5.1. Resources
> **Для публичного API v1 использовать JSON:API ресурсы Laravel 13** (`JsonApiResource`) — они дают стандартизированный формат, sparse fieldsets, includes и правильные заголовки.
> Для внутренних Inertia-страниц можно использовать обычные `JsonResource`.
> **Связь с Actions/Services**: Resources не содержат бизнес-логики. Если для трансформации нужны вычисления — источник данных — сервис/action, а Resource только оборачивает результат.

- [ ] `UserResource`, `UserProfileResource`
- [ ] `PostResource` (JSON:API, краткая) и `PostDetailResource` (JSON:API, полная)
- [ ] `TagResource`, `TagAliasResource`
- [ ] `ArtistResource`, `ArtistUrlResource`
- [ ] `CommentResource`
- [ ] `ForumTopicResource`, `ForumPostResource`
- [ ] `PoolResource`, `PoolPostResource`
- [ ] `NoteResource`
- [ ] `DmailResource`, `DmailThreadResource`
- [ ] `JobTaskResource`
- [ ] `FlaggedPostResource`
- [ ] `ModerationActionResource`

### 5.2. FormRequests
- [ ] `StorePostRequest`, `UpdatePostRequest`
- [ ] `StoreTagRequest`, `UpdateTagRequest`
- [ ] `StoreTagAliasRequest`, `UpdateTagAliasRequest`
- [ ] `StoreTagImplicationRequest`, `UpdateTagImplicationRequest`
- [ ] `StoreArtistRequest`, `UpdateArtistRequest`
- [ ] `StoreCommentRequest`, `UpdateCommentRequest`
- [ ] `StoreForumTopicRequest`, `StoreForumPostRequest`
- [ ] `StorePoolRequest`, `UpdatePoolRequest`, `AddPostToPoolRequest`
- [ ] `StoreNoteRequest`, `UpdateNoteRequest` (валидация `geometry` по `type` — по схеме разработчика)
- [ ] `StoreDmailRequest`
- [ ] `UpdateUserSettingsRequest`, `UpdateUserProfileRequest`
- [ ] `VotePostRequest`
- [ ] `StoreFlagRequest`

**Приёмка фазы 5:** для каждого FormRequest — Pest-тест (валидный/невалидный вход). Для каждого Resource — снапшот-тест ответа (для JSON:API — проверить соответствие структуре `data.type`/`data.id`/`attributes`).

---

## ФАЗА 6. Базовые Svelte-компоненты (TypeScript)

> Все компоненты — с `<script lang="ts">`. Использовать shadcn-svelte как базу, где возможно (кнопки, инпуты, модалки, таблицы).

### 6.1. UI-kit
- [ ] `ui/Button.svelte` (primary/secondary/danger/ghost, размеры, loading)
- [ ] `ui/Input.svelte`, `ui/Textarea.svelte`, `ui/Select.svelte`, `ui/Checkbox.svelte`, `ui/Radio.svelte`
- [ ] `ui/Modal.svelte` (portal, ESC, focus trap)
- [ ] `ui/Dropdown.svelte`, `ui/Tooltip.svelte`
- [ ] `ui/Badge.svelte` (цвета по категориям тегов)
- [ ] `ui/Spinner.svelte`, `ui/Alert.svelte`
- [ ] `ui/Pagination.svelte`, `ui/EmptyState.svelte`
- [ ] `ui/Card.svelte`, `ui/Tabs.svelte`

### 6.2. Формы и таблицы
- [ ] `forms/FormField.svelte`, `forms/FormError.svelte`
- [ ] `tables/DataTable.svelte`, `tables/DataTableRow.svelte`

### 6.3. Доменные компоненты
- [ ] `posts/PostCard.svelte` — поддержка видео: `<video>` для `file_ext` ∈ `webm`, `mp4`; `<img>` для остальных. Превью для видео — `PostFile.type = 'preview'` (кадр-обложка).
- [ ] `posts/PostGrid.svelte` — ленивая загрузка превью, для видео — постер, не автовоспроизведение.
- [ ] `tags/TagPill.svelte`, `tags/TagInput.svelte` (автодополнение через `/api/v1/tags/autocomplete`, debounce, типы)
- [ ] `users/UserAvatar.svelte`
- [ ] `notes/NoteOverlay.svelte` (рендер `geometry` jsonb)
- [ ] `layout/Header.svelte`, `layout/Sidebar.svelte`, `layout/Footer.svelte`
- [ ] `layout/FlashMessages.svelte`

**Приёмка фазы 6:** каждый компонент виден на `pages/Dev/UiKit.svelte` (только dev) во всех состояниях; TypeScript не ругается.

---

## ФАЗА 7. Inertia-страницы (CRUD)

> Без сложной логики. Real-time, drag&drop, интерактив — в `TZ_DEVELOPER.md`.
> Все страницы — `resources/js/pages/{Module}/{Page}.svelte` с `lang="ts"`.

### 7.1. Аутентификация (уже есть в starter kit — адаптировать)
- [ ] `pages/auth/Login.svelte`, `Register.svelte`, `ForgotPassword.svelte`, `ResetPassword.svelte`, `VerifyEmail.svelte`

### 7.2. Профиль
- [ ] `pages/profile/Show.svelte`, `Edit.svelte`, `Blacklist.svelte`, `Subscriptions.svelte`

### 7.3. Посты
- [ ] `pages/posts/Index.svelte` (сетка + фильтры + пагинация)
- [ ] `pages/posts/Show.svelte` (пост + теги + комментарии + заметки + видео)
- [ ] `pages/posts/Create.svelte` (базовая форма без drag&drop)
- [ ] `pages/posts/Edit.svelte`
- [ ] `pages/posts/Favorites.svelte`

### 7.4. Теги
- [ ] `pages/tags/Index.svelte`, `Show.svelte`, `Edit.svelte`, `Aliases.svelte`, `Implications.svelte`

### 7.5. Художники
- [ ] `pages/artists/Index.svelte`, `Show.svelte`, `Edit.svelte`

### 7.6. Комментарии
- [ ] `pages/comments/Index.svelte` (модерация)
- [ ] `comments/CommentList.svelte`, `comments/CommentForm.svelte`

### 7.7. Форум
- [ ] `pages/forum/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte`

### 7.8. Пулы
- [ ] `pages/pools/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte`

### 7.9. Заметки
- [ ] `pages/notes/Index.svelte` (модерация)
- [ ] `notes/NoteEditor.svelte` (базовая форма координат + текст)

### 7.10. DMail
- [ ] `pages/dmails/Index.svelte`, `Show.svelte`, `Create.svelte`

### 7.11. Админка
- [ ] `pages/admin/users/Index.svelte`, `Show.svelte`
- [ ] `pages/admin/bans/Index.svelte`, `Create.svelte`
- [ ] `pages/admin/ip-bans/Index.svelte`, `Create.svelte`
- [ ] `pages/admin/flagged/Index.svelte` (без real-time)
- [ ] `pages/admin/jobs/Index.svelte`
- [ ] `pages/admin/analytics/Dashboard.svelte` (заглушка)
- [ ] `pages/admin/settings/Index.svelte`

**Приёмка фазы 7:**
- все страницы открываются;
- формы отправляются через Inertia;
- ошибки валидации и flash-сообщения отображаются;
- **для страниц из `docs/props-contract.md` — props в контроллере и `interface Props` в Svelte совпадают с контрактом;**
- **для остальных страниц — `interface Props` присутствует и заполнен по образцу Resources.**

---

## ФАЗА 8. Базовые контроллеры и маршруты

> Сложные операции (upload, vote, moderation с broadcast) — у разработчика. Здесь — «скелет»: контроллер + маршрут + Inertia::render / Resource, без продвинутой логики.
> **Использовать PHP-атрибуты Laravel 13:** `#[Middleware(...)]`, `#[Authorize(...)]` на методах контроллеров вместо `$this->middleware()`.
> **Тонкие контроллеры** (0.4): вся бизнес-логика — в заготовках `Actions`/`Services` с `TODO`.

- [ ] `AuthController` (login, register, logout, forgot, reset)
- [ ] `ProfileController` (show, edit, update, blacklist CRUD, subscriptions CRUD)
- [ ] `PostController` (index, show, create, store — заготовка, edit, update, destroy)
- [ ] `FavoriteController` (index, store, destroy)
- [ ] `TagController` (index, show)
- [ ] `TagAliasController` (index, store, approve, reject)
- [ ] `TagImplicationController` (index, store, approve, reject)
- [ ] `ArtistController` (index, show, create, store, edit, update, destroy)
- [ ] `CommentController` (index, store, destroy)
- [ ] `ForumTopicController` (index, show, store, edit, update, destroy, lock, sticky)
- [ ] `ForumPostController` (store, destroy)
- [ ] `PoolController` (index, show, create, store, edit, update, destroy, addPost, removePost, reorder)
- [ ] `NoteController` (store, update, destroy, versions)
- [ ] `DmailController` (index, show, store)
- [ ] `FlaggedPostController` (index, resolve)
- [ ] `Admin\UserController` (index, show, updateRole, ban, unban)
- [ ] `Admin\BanController` (index, create, store, destroy)
- [ ] `Admin\IpBanController` (index, create, store, destroy)
- [ ] `Admin\JobTaskController` (index, show, retry, cancel)
- [ ] `Admin\AnalyticsController` (dashboard — заглушка)
- [ ] `Admin\SettingController` (index, update)

**Заготовки Actions/Services** (с `// TODO` + `@see docs/pseudocode/...`):
- [ ] `app/Actions/Posts/VotePostAction.php`, `CreatePostAction.php`, `UpdatePostTagsAction.php`
- [ ] `app/Actions/Tags/ApproveTagAliasAction.php`, `ApproveTagImplicationAction.php`, `MassEditTagsAction.php`
- [ ] `app/Actions/Moderation/FlagPostAction.php`, `ResolveFlagAction.php`, `BanUserAction.php`, `BanIpAction.php`
- [ ] `app/Actions/Notes/SaveNoteAction.php`
- [ ] `app/Actions/Artists/MergeArtistsAction.php`
- [ ] `app/Services/ImageProcessing/ImageService.php` (в терминах `intervention/image`)
- [ ] `app/Services/ImageProcessing/VideoService.php` (в терминах `pbmedia/laravel-ffmpeg`)
- [ ] `app/Services/Search/PostSearchService.php`
- [ ] `app/Services/Tags/TagResolverService.php`, `RelatedTagsService.php`
- [ ] `app/Services/Notes/GeometryService.php`
- [ ] `app/Services/Artists/UrlNormalizerService.php`

**Маршруты:**
- [ ] `routes/web.php` — Inertia с `auth`/`role`
- [ ] `routes/api.php` — `/api/v1/*` с `auth:sanctum`
- [ ] `routes/channels.php` — пустая заготовка

**Приёмка фазы 8:**
- все маршруты отвечают 200/302;
- API возвращает Resource (JSON:API);
- контроллеры передают ровно те props, что требует `interface Props` соответствующей страницы;
- все нетривиальные операции делегированы в `app/Actions/` или `app/Services/` (заготовки созданы AI, тела — `TODO` для разработчика);
- **для задач из списка 0.5 создан псевдокод в `docs/pseudocode/{Module}/{ActionName}.md`**;
- методы контроллеров ≤ 15 строк;
- контроллеры не содержат `DB::transaction`, `broadcast`, `Cache::forget`, работы с файлами, `if/else` бизнес-правил;
- feature-тесты зелёные.

---

## ФАЗА 9. Переводы (ru + en)

- [ ] `lang/ru/common.php` (кнопки, статусы, навигация)
- [ ] `lang/ru/validation.php`, `lang/ru/auth.php`
- [ ] `lang/ru/posts.php`, `tags.php`, `forum.php`, `pools.php`, `notes.php`, `dmails.php`, `users.php`, `admin.php`
- [ ] То же для `lang/en/` (перевод по ключам — можно машинный, с пометкой на вычитку)
- [ ] Grep-скрипт в CI: каждый `$t('...')` из `resources/js/` есть в обоих языках

**Приёмка фазы 9:** скрипт-проверка зелёная, `$t` работает без fallback на ключ.

---

## ФАЗА 10. Базовые тесты

- [ ] Pest-тесты на все модели (create + relations) — минимум 50
- [ ] Feature-тесты на все CRUD-контроллеры — минимум 40
- [ ] Feature-тесты на Inertia-страницы (200 + `assertInertia` с `hasAll([...])` для всех ключей `interface Props`) — минимум 20
- [ ] Тест на локализацию (ru/en)
- [ ] Тест на роли (guest/user/moderator/admin запрещены к чужим действиям)
- [ ] Тест на `posts.tags_array` (запись `text[]` и чтение через Eloquent)
- [ ] Тест на JSON:API ресурсы (структура ответа)
- [ ] Тест, что каждый нетривиальный метод контроллера вызывает Action/Service (проверка через мок/шпион или `assertActionCalled`)

**Приёмка фазы 10:** `php artisan test` зелёный, покрытие ≥ 70%.

---

## ФАЗА 11. Финальная сборка (базовая)

- [ ] README с инструкцией запуска (Laravel 13 + Svelte starter kit + медиа-зависимости)
- [ ] Актуальный `.env.example`
- [ ] Все TODO вычищены или оформлены задачами
- [ ] CI (GitHub Actions): Pint + Pest + TypeScript check + build Svelte
- [ ] `npm run build` без ошибок

---

## Что нейросеть НЕ делает

- **Не реализует тела Actions/Services** — создаёт только заготовки с сигнатурами и `TODO` (см. 0.4) + псевдокод в `docs/pseudocode/` (см. 0.5).
- **Не пишет рабочий PHP в псевдокоде** — только структурированный алгоритм (раздел 11 `TZ_DEVELOPER.md`).
- **Не реализует обработку медиа** — не пишет `ImageService`, `VideoService`, не вызывает `Intervention Image` или `FFMpeg`. Создаёт только заготовки (`// TODO`) + псевдокод.
- **Не настраивает Docker под медиа** — не устанавливает `imagick`/`ffmpeg`, не правит `Dockerfile`. Это делает разработчик на Фазе 1.
- Не настраивает Laravel Reverb и broadcast-события.
- Не пишет Policies (только регистрация ролей в Seeder).
- Не настраивает Horizon, очередь, rate limiting.
- Не реализует поиск (`tsvector`, скоупы ранжирования, булева логика).
- Не реализует PostgreSQL-триггеры для `search_vector` (создаёт заготовки-миграции).
- Не реализует сложную бизнес-логику: голосование со скорингом, разрешение флагов, применение импликаций тегов, слияние художников.
- Не работает с аналитикой (сбор событий, агрегаты).
- Не настраивает безопасность (CSP, sanitization, SSRF).
- Не пишет E2E-тесты.
- Не настраивает Passkeys (только добавляет поля в миграции, если решено на Фазе 0).

Все эти пункты — в `TZ_DEVELOPER.md`.
