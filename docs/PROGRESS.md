# Прогресс работ (память между сессиями)

> Этот файл — «передачка» между вечерами. Агент читает его **в начале** работы и обновляет **в конце** каждого блока.
> Последнее обновление: **2026-11-13** (Фаза 0 закрыта, репозиторий инициализирован и запушен, правки мастер-документов по ADR-0007 и ADR-0010 внесены).
>
> **Рабочая папка сессии — `D:\Work folder\Orphen\AI Projects\moebooru\`** (здесь лежат `AGENTS.md`, `docs/` и проект `moebooru.develop/`). GitHub: <https://github.com/alexrzl/moebooru> (private).

## Где мы сейчас

| Параметр          | Значение                                                          |
|-------------------|-------------------------------------------------------------------|
| Фаза разработчика | **Фаза 0 — закрыта 2026-11-13**                                   |
| AI-фаза           | **AI-Фаза 1: блок 1.1 закрыт; блоки 1.2–1.3 в работе**            |
| Статус            | в работе; изменения блока 1.1 закоммичены и запушены (`main`)      |
| Репозиторий       | <https://github.com/alexrzl/moebooru> (`origin`)                  |
| Проект            | `moebooru.develop/` — Laravel 13.42 + `laravel/svelte-starter-kit`|

## Сделано

- [x] Пройдены все 19 пунктов чек-листа Фазы 0 (`docs/dev-phase-00.md`) — по каждому задан вопрос с вариантами, ответы записаны.
- [x] Созданы 17 ADR в `docs/adr/` + индекс `docs/adr/README.md` (таблица решений + список открытых правок мастер-документов).
- [x] `docs/props-contract.md` — утверждён как есть (глобальные props + 6 ключевых страниц; остальные страницы — по образцу `*Resource`) — ADR-0017.
- [x] Формат псевдокода (`TZ_DEVELOPER.md`, раздел 11) и правило «AI пишет псевдокод для задач `TZ_AI.md` 0.5» согласованы без изменений — ADR-0017.
- [x] Медиа-стек зафиксирован: `intervention/image` v4 + Imagick, `pbmedia/laravel-ffmpeg` v8, видео WebM+MP4 на старте, `spatie/laravel-medialibrary` — **нужна** — ADR-0006/0007/0008.
- [x] Инфраструктурные решения: Reverb (ADR-0003), поиск `tsvector` (ADR-0004), локальный диск `media` (ADR-0005), RBAC spatie (ADR-0002), JSON:API + cursor (ADR-0009).
- [x] Решения по политике: Passkeys (ADR-0012), открытая регистрация / гость только читает / 2FA опционально (ADR-0013), лимиты 50 МБ / 500 МБ (ADR-0014), окружения local/staging/prod (ADR-0015), email SMTP (ADR-0016), формат тегов (ADR-0010), геометрия заметок (ADR-0011), схема БД (ADR-0001).
- [x] **Git и GitHub настроены:** установлены Git 2.56.0 и GitHub CLI 2.104.0 (winget), вход в аккаунт `alexrzl`, автор коммитов — `alexrzl <26258152+alexrzl@users.noreply.github.com>`.
- [x] **Репозиторий создан:** документы и проект перенесены в `AI Projects\moebooru\`, `git init` (ветка `main`), первый коммит `00d1bab` (53 файла), private-репозиторий <https://github.com/alexrzl/moebooru> и push.
- [x] **Правки мастер-документов по ADR-0007 внесены (2026-11-13):** `spatie/laravel-medialibrary` переведена из «опционально» в обязательные — `TZ_DEVELOPER.md` 1.4.2 (плюс описание границы с `post_files`), Фаза 1 (1.1), раздел 8; `TZ_AI.md` 1.2; `docs/ai-phase-01.md` 1.2; `docs/dev-phase-01.md` 1.1. Добавлена публикация `config/media-library.php` и миграций пакета (таблица `media`).
- [x] **Правки мастер-документов по ADR-0010 внесены (2026-11-13):** `TZ_DEVELOPER.md` 4.2 — добавлен явный формат `tags_array`/`tags_string` (подчёркивания в БД, порядок по категориям, разделитель — пробел, заполняет только `UpdatePostTagsAction`); 6.2 — `normalizeName()` как приведение ввода к формату БД; обновлён `docs/dev-phase-06.md` 6.2.
- [x] **AI-Фаза 1, блок 1.1 (2026-11-13):** создан каркас `moebooru.develop/` — Laravel 13.42 + `laravel/svelte-starter-kit` (Svelte 5, Inertia 3, TS, Tailwind 4, shadcn-svelte, Fortify 1.42, Wayfinder, Pest 5.3); удалены демо-страница `pages/Welcome.svelte` и passkey-UI; **Passkeys выключены по ADR-0012** (таблица `passkeys` в миграциях сохранена, тест `PasskeysDisabledTest`); `/` рендерит `Dashboard` (тест `ExampleTest`); `AppLayout.svelte` дополнен футером.
- [x] **Проверки блока 1.1:** `npm run build` ✓ · `npm run types:check` (svelte-check) 0 ошибок · `pint --test` ✓ 56 файлов · `php artisan test` ✓ 44 passed.
- [x] **Правка ТЗ по Pest:** `TZ_AI.md` 1.2 и `docs/ai-phase-01.md` 1.2 — `pestphp/pest: ^5.0` (PHPUnit 13 как его зависимость) вместо `^4.0` / `phpunit ^12.0`.

## В работе (не закончено!)

**AI-Фаза 1, блок 1.2 «Базовая инфраструктура» — не начат.** Ждёт логин/пароль PostgreSQL от человека.

- [ ] `.env.example`, `docker-compose.yml` (app, postgres:16, redis:7), `config/database.php` (pgsql), `config/broadcasting.php` (Reverb — заглушка), `config/filesystems.php` (диск `media`), каталоги `storage/app/media/{originals,previews,samples,frames}`
- [ ] Пакеты: `spatie/laravel-permission ^8.3`, `laravel/horizon ^5.48`, `laravel/reverb ^1.11`, `laravel/sanctum ^4.3` + медиа-пакеты (`intervention/image ^4.0`, `intervention/image-laravel ^1.0`, `pbmedia/laravel-ffmpeg ^8.0`, `spatie/laravel-medialibrary ^11.0`) и публикация их конфигов
- [ ] БД: создать `moebooru_develop` (вместо `moebooru.develop` с точкой), прописать в `.env`, убрать неиспользуемый `database/database.sqlite`

**AI-Фаза 1, блок 1.3 «Локализация» — не начат:** `lang/ru|en`, `config/app.php` (`ru`/fallback `en`), `app/Http/Middleware/SetLocale.php` + регистрация в `bootstrap/app.php`, `resources/js/stores/locale.ts`, `resources/js/composables/useT.ts`, `locale`+`translations` в `HandleInertiaRequests`.

**Хвосты блока 1.1 (ждут PostgreSQL):**

- [ ] Живая проверка рендеринга `/` в браузере и `composer run dev` — в `.env` `SESSION_DRIVER`/`CACHE_STORE`/`QUEUE_CONNECTION` = `database`, без БД любой HTTP-запрос падает.

## Следующие шаги

1. **Получить от человека логин/пароль PostgreSQL** (пользователь с правом `CREATE DATABASE`) → блок 1.2.
2. Блок 1.3 (локализация) → закрыть AI-Фазу 1 (чек-лист, этот файл, коммит + push).
3. Параллельно — зона разработчика (`docs/dev-phase-01.md`): `Dockerfile` с `imagick`/`ffmpeg`/`libvips`, Horizon, Reverb, чек-лист 1.4.6 `TZ_DEVELOPER.md`.
4. **Стоп-вопрос перед Фазой 3** (медиа): определить границу `spatie/laravel-medialibrary` ↔ `post_files` — какая модель получает коллекцию и какие конверсии делает пакет, а какие `ImageService` (ADR-0007).

## Принятые решения (не менять без ADR)

| Решение                                                              | Где зафиксировано                                    |
|----------------------------------------------------------------------|------------------------------------------------------|
| Схема БД PostgreSQL 16 — по разделу 4 без изменений                  | `docs/adr/0001-database-schema.md`                   |
| RBAC: `spatie/laravel-permission`, роли `guest/user/moderator/admin` | `docs/adr/0002-rbac-roles-and-permissions.md`        |
| Real-time: Laravel Reverb + Redis pub/sub; каналы/события раздела 6  | `docs/adr/0003-realtime-reverb.md`                   |
| Поиск: PostgreSQL `tsvector` + GIN + триггеры; внешних движков нет   | `docs/adr/0004-search-tsvector.md`                   |
| Хранение файлов: локальный диск `media` + интерфейс под S3           | `docs/adr/0005-file-storage-local-disk.md`           |
| Медиа-стек: Intervention Image v4 (Imagick) + Laravel FFMpeg v8      | `docs/adr/0006-media-stack-imagick-ffmpeg.md`        |
| `spatie/laravel-medialibrary` — **нужна** (не «опционально»)         | `docs/adr/0007-spatie-media-library.md`              |
| Видео-посты на старте: WebM + MP4                                    | `docs/adr/0008-video-posts.md`                       |
| API v1: JSON:API + cursor-пагинация                                  | `docs/adr/0009-api-jsonapi-cursor-pagination.md`     |
| Теги: в БД подчёркивания, порядок по категориям, разделитель — пробел | `docs/adr/0010-post-tags-format.md`                  |
| Геометрия заметок: 4 типа, координаты 0..1                            | `docs/adr/0011-notes-geometry-format.md`             |
| Passkeys: таблица в миграциях сейчас, включение позже                 | `docs/adr/0012-passkeys.md`                          |
| Открытая регистрация · гость только читает · 2FA опционально          | `docs/adr/0013-auth-policy.md`                       |
| Лимиты загрузки: 50 МБ изображение / 500 МБ видео, одинаково для ролей | `docs/adr/0014-upload-limits.md`                     |
| Окружения: local / staging / prod; хостинг — отложен до Фазы 12        | `docs/adr/0015-environments-and-hosting.md`          |
| Email: SMTP, на local — `log`/Mailpit                                 | `docs/adr/0016-email-provider.md`                    |
| `docs/props-contract.md` как есть + формат псевдокода (раздел 11)     | `docs/adr/0017-ai-docs-conventions.md`               |

## Открытые вопросы к человеку

1. **PostgreSQL (локальный):** пришлите логин/пароль пользователя с правом `CREATE DATABASE` — создам БД `moebooru_develop`, пропишу `.env` и закрою блок 1.2. (Текущее имя БД `moebooru.develop` с точкой меняем на `moebooru_develop`.)
2. **Тесты на sqlite:** `phpunit.xml` сейчас `DB_CONNECTION=sqlite` / `:memory:`, а ТЗ требует PostgreSQL-специфику (`text[]`, `jsonb`, `tsvector`, GIN). Переводить тесты на PostgreSQL уже в блоке 1.2 или на AI-Фазе 2 (миграции)?
3. **Граница Media Library ↔ `post_files`** (ADR-0007) — нужен ответ до Фазы 3 (медиа).
4. **Хостинг prod** (VPS / bare-metal / cloud) — нужен до Фазы 12 (ADR-0015).
5. **Русский полнотекст:** использовать ли словарь `russian` в `update_post_search_vector()` — решается на Фазе 4 (ADR-0004).

## Как продолжить

Открывать новую сессию **в папке `D:\Work folder\Orphen\AI Projects\moebooru\`** (не в родительской `AI Projects`), иначе `AGENTS.md` и `docs/` не подхватятся.

Скопировать в новую сессию:

```text
Прочитай AGENTS.md, docs/PROGRESS.md и docs/dev-phase-01.md.
Продолжай с раздела «Следующие шаги». Сначала покажи план.
```

Перед завершением вечера: обновить этот файл, отметить чек-лист фазы, сделать `git commit` и `git push` (репозиторий `origin` = <https://github.com/alexrzl/moebooru>).

## Заметки по окружению (Windows, локальная машина)

- Установлены: Git 2.56, GitHub CLI 2.104 (вход `alexrzl`), Composer 2.11, PHP 8.4.27 (winget), Node 26 + npm, Laravel Installer 5.33, Docker Desktop 27.3 (демон **не запущен**).
- `git`/`gh` не видны в PATH процессов DSH — использовать полные пути или обновлять `$env:Path` из Machine + User.
- **`npm run build`, `npm install`, `pint`, `composer` требуют расширенного доступа** (пишут временные файлы вне рабочей папки) — в песочнице падают с ошибкой temp-файла.
- Локальный PostgreSQL 16 слушает `127.0.0.1:5432` (нужен пароль); в `.env` стоит `root` без пароля.
- PHP (winget): `imagick` **отсутствует** (`php_imagick.dll` нет), `exif` есть в `ext/`, но не включён в `php.ini` — медиа-расширения ставить на Фазе 1 разработчика (Docker).
