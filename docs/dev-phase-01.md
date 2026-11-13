# Фаза 1 — Инфраструктура и DevOps

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 1). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус: почти закрыта (2026-11-13).** Осталось: запустить `docker compose up` (нужен работающий Docker Desktop) и убедиться, что CI зелёный на GitHub.

### ФАЗА 1. Инфраструктура и DevOps

#### 1.1. Docker-окружение
- [x] `docker-compose.yml`: app (php-fpm, PHP 8.4), nginx, **postgres:16**, redis:7, horizon, reverb, vite (dev) — 7 сервисов, `docker compose config` валиден; порт PostgreSQL проброшен на **5433** (локальный PG занимает 5432)
- [x] `Dockerfile` multi-stage (dev с Xdebug, prod без) — стадии `base` (PHP 8.4-fpm + imagemagick/ffmpeg/libvips/exiftool + `imagick`/`exif`/`fileinfo`/`mbstring`/`gd`/`intl`/`pdo_pgsql`/`zip`/`opcache`), `dev` (+Xdebug), `assets` (сборка фронтенда), `prod` (OPcache, `--no-dev`)
- [x] Volumes для `storage/app/media` (dev — bind, prod — volume) — в dev-bind: проект + `storage/app/media`; named volumes для postgres/redis. Prod-вариант (volume для медиа) — в `docker-compose.prod.yml` на Фазе 12
- [x] `.dockerignore`, `Makefile` (`make up`, `make migrate`, `make test`) — есть; `make` 4.4.1 установлен в Windows, `make help` проверен
- [x] Инициализационный SQL для dev: `CREATE EXTENSION IF NOT EXISTS pg_trgm;` — `docker/postgres/init/01-extensions.sql` (+ расширение создано в локальных БД `moebooru_develop` и `moebooru_develop_test`, pg_trgm 1.6)
- [x] **Установить системные медиа-зависимости** (см. 1.4.1): `imagemagick`, `ffmpeg`, `libvips`, `libimage-exiftool-perl`, PHP-расширения `imagick`, `exif`, `fileinfo`, `mbstring` — в Dockerfile и **локально в Windows**: ImageMagick 7.1.2-34 (winget), php_imagick 3.8.1 (DLL 8.4-ts-vs17-x64 + зависимости ImageMagick рядом с `php.exe`), FFmpeg 9.0.2, ExifTool 13.61; `exif` и `imagick` включены в `php.ini`
- [x] **Установить Composer-пакеты медиа-стека** (см. 1.4.2): `intervention/image` 4.4.1, `intervention/image-laravel` 4.1.1, `pbmedia/laravel-ffmpeg` 8.9.0, `spatie/laravel-medialibrary` 11.23.13
- [x] **Опубликовать и настроить** `config/intervention-image.php` (драйвер `Imagick`, `decodeAnimation: true`) — драйвер задаётся FQCN; `IMAGE_DRIVER` из `.env` маппится в класс (v4 не принимает строку)
- [x] **Опубликовать и настроить** `config/laravel-ffmpeg.php` (пути к `ffmpeg`/`ffprobe`) — из `FFMPEG_PATH`/`FFPROBE_PATH`
- [x] **Опубликовать** `config/media-library.php` и выполнить миграции пакета (таблица `media`); границы с `post_files` — по ADR-0007 — конфиг есть, потолок файла 500 МБ (ADR-0014), стоп-вопрос по границе остаётся до Фазы 3
- [x] **Прописать в `.env`** `IMAGE_DRIVER`, `FFMPEG_PATH`, `FFPROBE_PATH`, `MEDIA_*` (см. 1.4.4) — локально Windows-пути к бинарникам, в `.env.example` — `/usr/bin/*` для Docker
- [x] **Пройти чек-лист 1.4.6** — локально все пункты зелёные (расширения, версии, AVIF/HEIC, JPG/PNG/GIF/WebP/AVIF → WebP, mp4/webm через FFMpeg, анимации GIF/WebP с извлечением кадров). Осталось: сборка Docker-образа и проверка бинарников внутри контейнера (ждёт Docker Desktop)

#### 1.2. CI/CD
- [x] GitHub Actions (GitLab CI не используется): Pint, PHPStan level 6+ (**level 7**), Pest, TypeScript check (`svelte-check`), Vite build — workflow лежит в **корне репозитория** (`.github/workflows/tests.yml`: GitHub Actions читает только корневой `.github`, проект — во вложенной папке, поэтому все шаги с `working-directory: moebooru.develop`), сервисы `postgres:16` + `redis:7`, отдельная тестовая БД, порядок: Pint → PHPStan → Pest → svelte-check → build
- [x] Покрытие (`--coverage --min=70`) — в CI-шаге Pest (`coverage: xdebug` в setup-php); первый прогон — **зелёный** (2026-11-13)
- [x] Сборка Docker-образа и пуш в registry (master) — job `docker`: сборка стадии `prod` + push в **GHCR** (`ghcr.io/alexrzl/moebooru`) на push в `main` и по тегам `v*`; первый прогон — **зелёный**, образ запушен
- [x] Автодеплой на staging (по тегу/ветке) — **заготовка** (job закомментирован): хостинг ещё не выбран (ADR-0015), включим на Фазе 12

#### 1.3. Конфигурация (Laravel 13: без Kernel, всё в `bootstrap/app.php`)
- [x] `.env.example` для всех окружений — один файл с блоками: базовые значения (local) + комментарии «что менять» для staging и prod
- [x] `config/app.php` (timezone, URL) — `timezone = Europe/Moscow`, `APP_URL` из env, `available_locales = ['ru','en']`
- [x] `config/database.php` — pgsql (пул подключений, `sslmode` для prod) — `sslmode` из `DB_SSLMODE` (`prefer`), `PDO::ATTR_PERSISTENT` из `DB_PERSISTENT` + комментарий про PgBouncer для prod
- [x] `config/filesystems.php` — диск `media` (`local`), заготовка `s3` — есть (плюс `MediaStorage`-интерфейс появится на Фазе 3)
- [x] `config/broadcasting.php` — Reverb — соединение `reverb` (пакет), в `.env.example` `BROADCAST_CONNECTION=reverb`; локально `log`, пока не поднят сервер Reverb
- [x] `config/horizon.php` — очереди `default`, `images`, `video`, `analytics`, `notifications`, супервизоры — 5 супервизоров с разными timeout/memory/nice + окружения `local` и `production`
- [x] `config/reverb.php` — опубликован
- [x] `config/fortify.php` — features, включая `passkeys` (если решено) — `registration`, `resetPasswords`, `emailVerification`, `twoFactorAuthentication`; **passkeys НЕ включены** (ADR-0012)
- [x] Регистрация middleware, exceptions, schedule — в `bootstrap/app.php` (никакого `app/Http/Kernel.php`) — Laravel 13-стиль; в web-группу добавлен `SetLocale`

#### 1.4. Мониторинг и логи
- [x] Sentry (backend + frontend) — `sentry/sentry-laravel ^4.30` + `@sentry/svelte`; DSN пустые, SDK выключен, включается переменными `SENTRY_LARAVEL_DSN` / `VITE_SENTRY_DSN`
- [x] Structured logging (JSON) — канал `json` в `config/logging.php` (Monolog `JsonFormatter`), для staging/prod рекомендован `LOG_STACK=daily,json`
- [x] Health-check `/health` (PostgreSQL `SELECT 1`, Redis ping, диск, очередь) — `HealthController`: 200/503, JSON со всеми проверками; Redis проверяется только если реально используется; тесты `tests/Feature/HealthCheckTest.php` + живая проверка (200, `status: ok`)
- [x] Horizon dashboard (защищён `auth` + `role:admin`) — Gate `viewHorizon` в `HorizonServiceProvider` (роль `admin` через spatie; в `local` — любой авторизованный, пока нет сидера ролей); `User` получил трейт `HasRoles`

**Приёмка фазы 1:** `docker compose up` поднимает всё — ⏳ **ждёт Docker Desktop** (движок не стартует); `make test` зелёный в CI — ✅ (оба джоба зелёные 2026-11-13); health-check 200 — ✅; чек-лист 1.4.6 пройден — ✅ (локально).

**Особенности CI, которые пришлось решить:** (1) workflow должен лежать в **корне** репозитория, а не во вложенной папке проекта; (2) фронтенд собирается **до** сборки образа — vite-плагин Wayfinder вызывает `php artisan wayfinder:generate` и требует PHP+vendor (внутри Docker-стадии это работало нестабильно); (3) в образе `mbstring`/`fileinfo` уже есть, а для `pecl install imagick` нужны `libmagickwand-dev` и `pkg-config`.

**Изменения в ТЗ по итогам фазы:** API Intervention Image в `TZ_DEVELOPER.md` 1.4.6 и ADR-0006/0017 приведён к v4 (`decodePath()`, `encodeUsingFormat(Format::WEBP)`; `fromPath()`/`make()`/`toWebp()` не существуют), `TZ_AI.md` 0.5 — то же.

---
