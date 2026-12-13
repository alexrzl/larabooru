# ADR — архитектурные решения проекта (Фаза 0)

> Архитектурные решения, принятые на Фазе 0 (`docs/dev-phase-00.md`). Источник истины по архитектуре — [`TZ_DEVELOPER.md`](../../TZ_DEVELOPER.md); ADR фиксирует **что решили и почему**, если решение не описано в ТЗ или уточняет его.
>
> **Правило:** зафиксированное решение не меняется молча. Изменение = новый ADR со статусом «заменяет ADR-NNNN» + правка мастер-документа в том же PR.
>
> Формат: `NNNN-kebab-case.md`. Статусы: `принято` · `заменено ADR-NNNN` · `отложено`.

| ADR | Решение | Пункт чек-листа Фазы 0 |
|-----|---------|------------------------|
| [0001](0001-database-schema.md) | Финальная схема БД PostgreSQL 16 — по разделу 4 | Утвердить финальную схему БД |
| [0002](0002-rbac-roles-and-permissions.md) | RBAC: `spatie/laravel-permission` + роли `guest/user/moderator/admin` + 30 разрешений | Утвердить роли и разрешения · ADR RBAC |
| [0003](0003-realtime-reverb.md) | Real-time: Laravel Reverb + Redis pub/sub + каналы/события раздела 6 | ADR real-time · Утвердить каналы и события |
| [0004](0004-search-tsvector.md) | Поиск: PostgreSQL `tsvector` + GIN, триггеры, `pg_trgm` опционально | ADR поиск |
| [0005](0005-file-storage-local-disk.md) | Хранение файлов: локальный диск `media` + интерфейс `MediaStorage` под S3 | ADR хранение файлов |
| [0006](0006-media-stack-imagick-ffmpeg.md) | Медиа-стек: `intervention/image` v4 (Imagick) + `pbmedia/laravel-ffmpeg` v8 | Зафиксировать медиа-стек |
| [0007](0007-spatie-media-library.md) | `spatie/laravel-medialibrary` — **нужна** (было «опционально») | Зафиксировать медиа-стек |
| [0008](0008-video-posts.md) | Видео-посты на старте: WebM + MP4 | Зафиксировать медиа-стек · Решить по видео-постам |
| [0009](0009-api-jsonapi-cursor-pagination.md) | API v1: JSON:API + cursor-пагинация | Утвердить формат ответа API |
| [0010](0010-post-tags-format.md) | `tags_array` / `tags_string`: подчёркивания, порядок по категориям, разделитель — пробел | Утвердить формат `tags_string`/`tags_array` |
| [0011](0011-notes-geometry-format.md) | Геометрия заметок: `rectangle`/`point`/`polygon`/`link`, координаты 0..1 | Утвердить форматы геометрии заметок |
| [0012](0012-passkeys.md) | Passkeys: таблица в миграциях сейчас, `Features::passkeys()` — позже | Решить по Passkeys |
| [0013](0013-auth-policy.md) | Открытая регистрация · гость только читает · 2FA опционально для всех | Решить по 2FA · гостевой доступ · регистрация |
| [0014](0014-upload-limits.md) | Лимиты загрузки: 50 МБ изображение / 500 МБ видео для авторизованных | Решить по лимитам загрузки |
| [0015](0015-environments-and-hosting.md) | Окружения: local/staging/prod; хостинг — отложен, требования к prod зафиксированы | Согласовать окружения · Решить по хостингу |
| [0016](0016-email-provider.md) | Email: SMTP + `log`/Mailpit на dev, без вендор-лока | Согласовать провайдера email |
| [0017](0017-ai-docs-conventions.md) | `docs/props-contract.md` как есть + формат псевдокода (раздел 11) | Создать `docs/props-contract.md` · Согласовать формат псевдокода |
| [0018](0018-permissions-matrix.md) | Полная матрица разрешений (41) по ролям: `user` 25 · `moderator` 38 · `admin` 41 · гость — 5 view-гейтов | AI-Фаза 2 не требовала; дополняет 5.3 (там только 9 строк) |
| [0019](0019-media-library-boundary.md) | Медиа: коллекции на `Post`; превью/сэмпл — конверсии пакета, кадры/видео — сервисы; путь только в `post_files.path`; кастомный `PathGenerator` | Стоп-вопрос перед Фазой 3 (открыт в ADR-0007) |
| [0020](0020-post-visibility.md) | Видимость поста: `public` / `unlisted` / `private` (private — автор и стафф, остальным 404) | Требование при планировании Фазы 3 (медиа) |
| [0021](0021-realtime-event-payloads.md) | Real-time: эталон — 13 событий таблицы раздела 6 + payload'ы `broadcastWith()`; `PostUploaded`/`PostProcessed` не создаются, на публичных каналах нет broadcast для `private`-постов | Стоп-вопрос перед Фазой 5 (расхождение ADR-0003 п. 5 с разделом 6) |
| [0022](0022-themes-and-color-schemes.md) | Темы: `appearance` (день/ночь) + `data-theme` (7 палитр: Nord, Dracula, Solarized, Gruvbox, Catppuccin, Tokyo Night, Rosé Pine + базовая), cookie/localStorage, Blade без мигания | Новая фича (запрошено 2026-11-18) |
| [0023](0023-user-handles.md) | Публичный `handle` пользователя (уникальный, 3–32 символа) для поиска получателя и упоминаний; внутренний `id` в публичных событиях не отдаётся | Нужен для DMail/упоминаний (AI-Фаза 7) |
| [0024](0024-api-v1-format-deviation.md) | API v1: плоский JSON `{data}` вместо JSON:API-документов (отклонение от ADR-0009, решение D-6); курсорная пагинация «горячих» списков, детерминированная сортировка (`score DESC, id DESC`), одна группа `v1` | Ревью 2026-11-28, B18/B8, решение владельца D-6 |
| [0025](0025-downloads-counter.md) | Счётчик скачиваний: `posts.downloads_count`, только `?download=1`, одно число на пост | Волна 14, решение владельца 2026-12-04 |
| [0026](0026-failed-upload-status-and-md5-release.md) | Сбойная обработка загрузки: статус `failed`, `md5` nullable (NULL = слот свободен), `preservingOriginal()` + temp до конца | A2 внешнего ревью 2026-12-12, решение владельца 2026-12-12 |
| [0027](0027-layer-boundaries.md) | Границы слоёв: Controllers — HTTP-адаптеры, Actions — запись, Services — чтение/домен, Support — чистые хелперы, Repositories — кэш-чтение | G6 внешнего ревью 2026-12-12, решение владельца 2026-12-13 |

## Связанные документы

- Схема БД, роли, каналы, форматы — [`TZ_DEVELOPER.md`](../../TZ_DEVELOPER.md), разделы 4–7.
- Контракт Inertia props — [`docs/props-contract.md`](../props-contract.md).
- Что сделано и что дальше — [`docs/PROGRESS.md`](../PROGRESS.md).

## Открытые вопросы, требующие правки мастер-документов (отдельным PR)

| Что | Где | Почему |
|-----|-----|--------|
| Хостинг prod (VPS / bare-metal / cloud) | `TZ_DEVELOPER.md` 8 · раздел 12 | Решение ADR-0015 |

> `spatie/laravel-medialibrary` (ADR-0007) — правка мастер-документов **выполнена 2026-11-13**: `TZ_DEVELOPER.md` 1.4.2, 1.1, раздел 8 · `TZ_AI.md` 1.2 · `docs/ai-phase-01.md` · `docs/dev-phase-01.md`.
> Формат тегов (ADR-0010) — правка мастер-документов **выполнена 2026-11-13**: `TZ_DEVELOPER.md` 4.2 (явный формат `tags_array`/`tags_string`) и 6.2 (`normalizeName()`) · `docs/dev-phase-06.md`.
