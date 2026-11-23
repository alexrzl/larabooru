# Фаза 8 — Аналитика

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 8). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 8. Аналитика

#### 8.1. Сбор событий
- [x] `app/Services/Analytics/AnalyticsService.php` — `track(string $event, array $props = [], ?Model $subject = null)` → очередь — сделано 2026-11-23: `track()` пишет через очередь, хэши IP/сессии, `normalizeQuery()`; `config/analytics.php` (enabled, retention, расписание)
- [x] Job `RecordAnalyticsEventJob` → `analytics_events` — сделано 2026-11-23: джоба в очереди `analytics` пишет `analytics_events`
- [x] Middleware `TrackPageView` на Inertia GET (кроме админки и API) — сделано 2026-11-23: только успешные Inertia-GET, кроме admin/api/dev; для `posts.show` дополнительно `posts.viewed`
- [x] Listeners: `PostUploaded`, `PostVote`, `CommentPosted`, `UserRegistered`, `UserLoggedIn` — сделано 2026-11-23: `RecordAnalyticsEventListener` на `Registered`, `CommentPosted`, `PostStatusChanged`; `searches.count` — из `PostSearchController`

#### 8.2. Агрегация
- [x] Job `AggregateDailyAnalyticsJob` — 03:00, агрегирует в `analytics_daily_aggregates` — сделано 2026-11-23: агрегация прошедшего дня, `updateOrCreate` (идемпотентно), планировщик в `config(analytics.aggregate_at)` = 03:00, broadcast `AnalyticsUpdated`
- [x] Метрики: `posts.uploaded`, `posts.viewed`, `users.registered`, `users.active`, `comments.posted`, `searches.count` — сделано 2026-11-23: `posts.uploaded`, `posts.viewed`, `users.registered`, `users.active` (distinct user_id за день), `comments.posted`, `searches.count`
- [x] Retention: `analytics_events` — 90 дней (BRIN-индекс ускоряет удаление по дате), агрегаты — бессрочно — сделано 2026-11-23: `PruneAnalyticsEventsJob` (пакетами по 5000, BRIN по `created_at`), 90 дней по умолчанию

#### 8.3. Дашборд
- [x] `Admin\AnalyticsController` — данные за период — сделано 2026-11-23: период `days` или произвольный `from`/`to` (обрезается по `max_days`), серии по дням, топ-20 тегов, топ-10 постов по score
- [x] `pages/admin/analytics/Dashboard.svelte` — LayerChart или Chart.js: — сделано 2026-11-23: 4 линейных графика (посты, просмотры, комментарии, пользователи) и bar-чарт топ-20 тегов — инлайновый SVG (без LayerChart/Chart.js: нет сети для npm), таблица топ-10 постов
  - Пользователи (line)
  - Посты (line + bar)
  - Топ-20 тегов (bar)
  - Топ-10 постов по score (table)
- [x] Фильтры: день / неделя / месяц / произвольный — сделано 2026-11-23: кнопки 1/7/30/90/365 дней + произвольный диапазон (`from`/`to`), лимит из конфига

#### 8.4. Внешняя аналитика
- [x] Plausible/Umami — скрипт в `AppLayout.svelte` (только prod), URL из `config('analytics.external.url')` — сделано 2026-11-23: shared-prop `analytics` из `HandleInertiaRequests`, инъекция скрипта в `AppLayout` (Plausible `/js/script.js`, Umami `/script.js`), только prod
- [x] Отключаемо через `config('analytics.external.enabled')` — сделано 2026-11-23: `config/analytics.php` → `external.enabled|provider|url|domain`, env `ANALYTICS_EXTERNAL_*`

**Приёмка фазы 8:** дашборд показывает реальные данные, события не теряются, внешний скрипт работает.

---
