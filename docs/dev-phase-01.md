# Фаза 1 — Инфраструктура и DevOps

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 1). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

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
