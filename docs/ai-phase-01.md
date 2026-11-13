# AI-фаза 1 — Инициализация проекта (Laravel 13 + Svelte 5)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 1». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 1. Инициализация проекта (Laravel 13 + Svelte 5)

### 1.1. Установка и каркас
- [x] Установить Laravel 13 через официальный installer (`laravel new`) и выбрать **Svelte starter kit**
  - Включает: Svelte 5, Inertia 3, TypeScript, TailwindCSS 4, shadcn-svelte, Fortify, Wayfinder
  - Установлено: Laravel Installer 5.33.0 → `laravel/svelte-starter-kit` dev-main, `laravel/framework 13.42`, Fortify 1.42, Pest 5.3, Node 26 / npm
- [x] Проверить, что starter kit содержит `resources/js/pages/`, `resources/js/components/`, `resources/js/layouts/` — есть, плюс `actions/`, `routes/`, `types/`, `wayfinder/` (Wayfinder)
- [x] Удалить неиспользуемые демо-страницы и компоненты starter kit — удалены `pages/Welcome.svelte` и passkey-UI (`ManagePasskeys`, `PasskeyRegister`, `PasskeyVerify`, `PasskeyItem`); `PlaceholderPattern.svelte` оставлен (используется `Dashboard.svelte`)
- [x] Создать layout `resources/js/layouts/AppLayout.svelte` (шапка, контент, футер) — стартер создал его как обёртку над `layouts/app/AppSidebarLayout.svelte` (sidebar-шелл, решение Фазы 1); добавлен футер с `© {year} {app_name}`
- [x] Создать тестовую Inertia-страницу `pages/Dashboard.svelte` — уже есть в starter kit (заглушка на `PlaceholderPattern`)
- [x] Проверить рендеринг Svelte через Inertia на `/` — маршрут `/` (name `home`) рендерит `Dashboard`; покрыто тестом `tests/Feature/ExampleTest.php` (`assertInertia()->component('Dashboard')`). Живая проверка в браузере — после подключения PostgreSQL (см. 1.2)
- [ ] Убедиться, что `composer run dev` (из starter kit) запускает Vite + PHP-сервер — ждёт PostgreSQL: `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` в `.env` указывают на `database`

**Отклонения от starter kit (по ADR):**
- **Passkeys выключены** (ADR-0012): `Features::passkeys(...)` убран из `config/fortify.php`, удалены passkey-UI и маршрут `.well-known/passkey-endpoints`, из `SecurityController` убраны props `canManagePasskeys`/`passkeys`; таблица `passkeys` в миграциях **сохранена** — тест `tests/Feature/Auth/PasskeysDisabledTest.php`.
- **Pest 5** вместо Pest ^4.0 из ТЗ (starter kit перевёл тесты на Pest 5; PHPUnit 13 идёт его зависимостью) — `TZ_AI.md` 1.2 обновлён.
- 2FA включена (`Features::twoFactorAuthentication`) — соответствует ADR-0013 (опционально для всех ролей).

**Приёмка:** `/` рендерит Svelte-компонент через Inertia; `npm run dev` и `npm run build` работают; TypeScript компилируется без ошибок.

### 1.2. Базовая инфраструктура
- [ ] Создать `.env.example` с параметрами PostgreSQL, Redis и медиа-стека
- [ ] Создать `docker-compose.yml` (app, **postgres:16**, redis:7 — по инструкции разработчика)
- [ ] Настроить `config/database.php` для PostgreSQL (pgsql-драйвер)
- [ ] Настроить `config/broadcasting.php` (Reverb — заглушка)
- [ ] Настроить `config/filesystems.php`: диск `media` (`storage/app/media`)
- [ ] Создать директории `storage/app/media/{originals,previews,samples,frames}`
- [ ] Установить `spatie/laravel-permission` (`^8.3`) и опубликовать конфиг
- [ ] Установить `laravel/horizon` (`^5.48`)
- [ ] Установить `laravel/reverb` (`^1.11`)
- [ ] Установить `laravel/sanctum` (`^4.3`)
- [ ] Убедиться, что `laravel/fortify` (`^1.38`) уже включён starter kit’ом
- [ ] Обновить `composer.json`: `laravel/framework: ^13.0`, `laravel/tinker: ^3.0`, `pestphp/pest: ^5.0` (PHPUnit 13 ставится как зависимость Pest — отдельной строкой не требуется)
- [ ] **Установить медиа-зависимости** (см. `TZ_DEVELOPER.md` 1.4):
  - [ ] Системные: `imagemagick`, `ffmpeg`, `libvips`, PHP-расширения `imagick`, `exif`, `fileinfo`, `mbstring` (через Dockerfile — по инструкции разработчика)
  - [ ] Composer: `intervention/image:^4.0`, `intervention/image-laravel:^1.0`, `pbmedia/laravel-ffmpeg:^8.0`, `spatie/laravel-medialibrary:^11.0` (обязательно — ADR-0007)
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
