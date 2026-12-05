# Larabooru — имиджборд

Larabooru — имиджборд на **Laravel 13 (PHP 8.3+) + Svelte 5 + Inertia.js 3 + PostgreSQL 16 + Redis 7 + Reverb**. Репозиторий содержит рабочую реализацию, мастер-ТЗ, ADR, документацию по фазам и контракт Inertia props.

Код, документация и ADR ведутся AI-агентом; история решений и текущее состояние — в [`docs/PROGRESS.md`](docs/PROGRESS.md).

## Документация

| Файл | Зачем |
|------|-------|
| [`TZ_DEVELOPER.md`](TZ_DEVELOPER.md) | Архитектура, слоистая архитектура, медиа-зависимости, roadmap 0–12, схема БД, роли и разрешения, каналы и события, форматы данных, глоссарий, Inertia props contract, формат псевдокода, общая приёмка |
| [`TZ_AI.md`](TZ_AI.md) | Принципы и соглашения, props contract, thin controllers, структура директорий, structured pseudocode, AI-фазы 1–11 с чек-листами |
| [`PROMPTS_AI.md`](PROMPTS_AI.md) | Готовые промпты-запускатели: системная роль, AI-фазы, псевдокод, ревью PR, «стоп-вопрос», синхронизация контракта |
| [`docs/README.md`](docs/README.md) | Индекс документации по фазам |
| [`docs/dev-phase-00.md`](docs/dev-phase-00.md) … [`docs/dev-phase-12.md`](docs/dev-phase-12.md) | Чек-листы и приёмка фаз 0–12 |
| [`docs/ai-phase-01.md`](docs/ai-phase-01.md) … [`docs/ai-phase-11.md`](docs/ai-phase-11.md) | Чек-листы AI-фаз |
| [`docs/props-contract.md`](docs/props-contract.md) | Рабочая копия контракта Inertia props (раздел 10) |
| [`docs/how-to-work.md`](docs/how-to-work.md) | Как устроена работа с репозиторием: документы, фазы, запуск |
| [`CHEATSHEET.md`](CHEATSHEET.md) | Короткая шпаргалка: старт сессии, постановка задачи, конец дня |

> **Источник истины — `TZ_DEVELOPER.md` и `TZ_AI.md`.** Файлы в `docs/` — их выжимка по фазам.

## Стек (зафиксирован)

- **Backend:** Laravel 13.x, PHP 8.3+, PostgreSQL 16+, Redis 7+, Horizon, Reverb
- **Frontend:** Svelte 5 (runes), Inertia.js 3, TypeScript, Vite, TailwindCSS 4, shadcn-svelte, Wayfinder
- **Медиа:** `intervention/image` (драйвер `Imagick`) + `pbmedia/laravel-ffmpeg` (детали — раздел 1.4)
- **RBAC и безопасность:** `spatie/laravel-permission`, Sanctum, Fortify
- **Поиск:** только PostgreSQL `tsvector` + GIN + `pg_trgm`, без внешних сервисов

Смена любого пункта — только через ADR (раздел 0 и 3 мастер-документа).

## Состояние проекта

- Волны 0–26 закрыты: ядро, медиа, поиск, real-time, API, модерация, тесты, a11y, пулы и удаление/передача вариантов.
- Тесты: **Pest 985 passed, 7 skipped**; PHPStan L7, Pint, переводы, svelte-check, tsc, Prettier, `vp check`, build — зелёные.
- Стенд: `lb.antipin.net` (smoke 8/8); тесты на стенде — отдельным деревом и чанками, см. `docs/deploy-stand.md` §11.
- Открыто: HTTPS для стенда (certbot, редирект, `APP_URL`, `REVERB_SCHEME`) и Фаза 12 «Деплой» (ждёт выбора хостинга).

## Приёмка

- **Тесты:** `php artisan test` (Pest), полный набор — без падений; для страниц есть `assertInertia` с ключами props.
- **Статика:** `./vendor/bin/phpstan analyse`, `./vendor/bin/pint --test`, `php artisan app:check-translations`.
- **Frontend:** `npm run types:check`, `npm run tsc`, `npm run check`, `npm run build`.
- **Правило props:** изменение props в контроллере = обновление `interface Props` + `assertInertia`-теста + `docs/props-contract.md` в одном коммите (раздел 10.4).
- **Документация:** мастер-документы и `docs/` не расходятся; изменения фиксируются в `docs/PROGRESS.md`.

## Быстрый старт: что читать в каком порядке

1. Этот файл — общее описание и правила.
2. `docs/PROGRESS.md` — что сделано, что в работе и следующие шаги.
3. `TZ_DEVELOPER.md`, разделы **1.3** (слои) и **1.4** (медиа-зависимости).
4. `TZ_DEVELOPER.md`, раздел **3** (порядок и параллелизм фаз) и **12** (общая приёмка).
5. `TZ_DEVELOPER.md`, разделы **4–7** — схема БД, роли, каналы, форматы.
6. `TZ_DEVELOPER.md`, раздел **10** и `docs/props-contract.md` — перед работой со страницами.
7. `TZ_DEVELOPER.md`, раздел **11** и `TZ_AI.md`, 0.5 — перед задачами с псевдокодом.
8. `AGENTS.md` — правила работы в этой папке.

## Атрибуция

Изображения для анимированного счётчика на главной странице
(`public/images/counter/0.png` … `9.png`) взяты из проекта
[Gelbooru 0.1.11](https://github.com/zixaphir/gelbooru-fork).
