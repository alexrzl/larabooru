# AI-фаза 1 — Инициализация проекта (Laravel 13 + Svelte 5)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 1». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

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
- [ ] Установить `laravel/horizon` (`^5.48`)
- [ ] Установить `laravel/reverb` (`^1.11`)
- [ ] Установить `laravel/sanctum` (`^4.3`)
- [ ] Убедиться, что `laravel/fortify` (`^1.38`) уже включён starter kit’ом
- [ ] Обновить `composer.json`: `laravel/framework: ^13.0`, `laravel/tinker: ^3.0`, `pestphp/pest: ^4.0`, `phpunit/phpunit: ^12.0`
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
