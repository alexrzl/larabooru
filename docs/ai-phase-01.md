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
- [x] Убедиться, что `composer run dev` (из starter kit) запускает Vite + PHP-сервер — поднимает `artisan serve` (8000), `npm run dev` (Vite+ 1.4.0, 5173), `reverb:start` (8080) и `horizon`; Horizon локально падает с «The PHP Redis extension is not installed» (нет `phpredis`, на Windows Horizon не работает) — ожидаемо

**Отклонения от starter kit (по ADR):**
- **Passkeys выключены** (ADR-0012): `Features::passkeys(...)` убран из `config/fortify.php`, удалены passkey-UI и маршрут `.well-known/passkey-endpoints`, из `SecurityController` убраны props `canManagePasskeys`/`passkeys`; таблица `passkeys` в миграциях **сохранена** — тест `tests/Feature/Auth/PasskeysDisabledTest.php`.
- **Pest 5** вместо Pest ^4.0 из ТЗ (starter kit перевёл тесты на Pest 5; PHPUnit 13 идёт его зависимостью) — `TZ_AI.md` 1.2 обновлён.
- 2FA включена (`Features::twoFactorAuthentication`) — соответствует ADR-0013 (опционально для всех ролей).

**Приёмка:** `/` рендерит Svelte-компонент через Inertia; `npm run dev` и `npm run build` работают; TypeScript компилируется без ошибок.

### 1.2. Базовая инфраструктура
- [x] Создать `.env.example` с параметрами PostgreSQL, Redis и медиа-стека — целевые драйверы (`SESSION/CACHE/QUEUE=redis`, `BROADCAST=reverb`), блок медиа (1.4.4), `APP_NAME=Moebooru`, `APP_LOCALE=ru`
- [x] Создать `docker-compose.yml` (**postgres:16**, redis:7) — только БД и Redis; порт PostgreSQL проброшен на **5433** (локальный PG занимает 5432); сервисы app/nginx/reverb/horizon и Dockerfile — зона разработчика
- [x] Настроить `config/database.php` для PostgreSQL (pgsql-драйвер) — `DB_CONNECTION=pgsql`, БД `moebooru_develop` создана, миграции применены
- [x] Настроить `config/broadcasting.php` (Reverb — заглушка) — `laravel/reverb` установлен, соединение `reverb` есть; в `.env.example` `BROADCAST_CONNECTION=reverb`, локально `log` до запуска сервера Reverb (Фаза 5, разработчик)
- [x] Настроить `config/filesystems.php`: диск `media` (`storage/app/media`, `visibility: private`)
- [x] Создать директории `storage/app/media/{originals,previews,samples,frames}` (+ `.gitignore` в каждой: каталоги в git, файлы — нет)
- [x] Установить `spatie/laravel-permission` (8.5.0) и опубликовать конфиг + миграцию таблиц ролей
- [x] Установить `laravel/horizon` (5.51.0) — на Windows потребовались заглушки `ext-posix`/`ext-pcntl` в `composer.json` (`config.platform`); `config/horizon.php` и `app/Providers/HorizonServiceProvider.php` опубликованы, провайдер зарегистрирован в `bootstrap/providers.php`; сам Horizon работает только в Linux/Docker
- [x] Установить `laravel/reverb` (1.13.0)
- [x] Установить `laravel/sanctum` (4.4.0) — конфиг + миграция `personal_access_tokens`
- [x] Убедиться, что `laravel/fortify` (`^1.38`) уже включён starter kit’ом — 1.42.0
- [x] Обновить `composer.json`: `laravel/framework: ^13.0`, `laravel/tinker: ^3.0`, `pestphp/pest: ^5.0` (PHPUnit 13 ставится как зависимость Pest — отдельной строкой не требуется)
- [x] **Установить медиа-зависимости** (см. `TZ_DEVELOPER.md` 1.4):
  - [ ] Системные: `imagemagick`, `ffmpeg`, `libvips`, PHP-расширения `imagick`, `exif`, `fileinfo`, `mbstring` (через Dockerfile — по инструкции разработчика) — **зона разработчика**; локально включён `exif` (DLL был в сборке PHP), `imagick` в winget-сборке отсутствует, `ffmpeg` не установлен
  - [x] Composer: `intervention/image` (4.4.1), `intervention/image-laravel` (4.1.1), `pbmedia/laravel-ffmpeg` (8.9.0), `spatie/laravel-medialibrary` (11.23.13) — обязательно, ADR-0007
  - [x] Опубликовать `config/intervention-image.php` — драйвер Imagick, `decodeAnimation: true`, `autoOrientation: true`, `strip: false`; **важно:** v4 принимает только FQCN драйвера, поэтому `IMAGE_DRIVER` из `.env` маппится в класс (`imagick` → `Intervention\Image\Drivers\Imagick\Driver`)
  - [x] Опубликовать `config/laravel-ffmpeg.php` — `FFMPEG_PATH` / `FFPROBE_PATH`, `threads: 12`, `timeout: 3600`
  - [x] Опубликовать `config/media-library.php` и выполнить миграции пакета (таблица `media`); границы с `post_files` — по ADR-0007 (стоп-вопрос перед Фазой 3)
  - [x] Прописать в `.env`: `IMAGE_DRIVER=imagick`, `FFMPEG_PATH`, `FFPROBE_PATH`, `MEDIA_*`
  - [x] Создать `config/media.php` — лимиты и форматы по ADR-0014 (50 МБ / 500 МБ, гость не загружает, 1 файл на пост), `config/media-library.php` — потолок 500 МБ; тест `tests/Feature/MediaConfigTest.php`
- [x] Тесты переведены на PostgreSQL: БД `moebooru_develop_test`, `phpunit.xml` → `pgsql`; неиспользуемый `database/database.sqlite` удалён

**Приёмка:** `php artisan migrate` создаёт стандартные таблицы Laravel + spatie + sanctum (+ `media`, `passkeys`) в PostgreSQL — **выполнено**. `docker compose up` поднимает окружение и чек-лист 1.4.6 — **зона разработчика** (демон Docker не запущен, медиа-зависимости и Dockerfile — его зона).

**Отклонения, зафиксированные при выполнении:**
- `intervention/image-laravel` — `^4.0` (в ТЗ `^1.0`, эта версия требует Laravel 10); поправлены `TZ_DEVELOPER.md` 1.4.2 и `TZ_AI.md` 1.2.
- `laravel/horizon` — заглушки `config.platform` для `ext-posix`/`ext-pcntl` (Windows); примечание добавлено в `TZ_AI.md` 1.2.
- `IMAGE_DRIVER=imagick` в `.env` — алиас; маппинг в FQCN живёт в `config/intervention-image.php`, потому что Intervention Image v4 не принимает строку.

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
