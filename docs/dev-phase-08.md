# Фаза 8 — Аналитика

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 8). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 8. Аналитика

#### 8.1. Сбор событий
- [ ] `app/Services/Analytics/AnalyticsService.php` — `track(string $event, array $props = [], ?Model $subject = null)` → очередь
- [ ] Job `RecordAnalyticsEventJob` → `analytics_events`
- [ ] Middleware `TrackPageView` на Inertia GET (кроме админки и API)
- [ ] Listeners: `PostUploaded`, `PostVote`, `CommentPosted`, `UserRegistered`, `UserLoggedIn`

#### 8.2. Агрегация
- [ ] Job `AggregateDailyAnalyticsJob` — 03:00, агрегирует в `analytics_daily_aggregates`
- [ ] Метрики: `posts.uploaded`, `posts.viewed`, `users.registered`, `users.active`, `comments.posted`, `searches.count`
- [ ] Retention: `analytics_events` — 90 дней (BRIN-индекс ускоряет удаление по дате), агрегаты — бессрочно

#### 8.3. Дашборд
- [ ] `Admin\AnalyticsController` — данные за период
- [ ] `pages/admin/analytics/Dashboard.svelte` — LayerChart или Chart.js:
  - Пользователи (line)
  - Посты (line + bar)
  - Топ-20 тегов (bar)
  - Топ-10 постов по score (table)
- [ ] Фильтры: день / неделя / месяц / произвольный

#### 8.4. Внешняя аналитика
- [ ] Plausible/Umami — скрипт в `AppLayout.svelte` (только prod), URL из `config('analytics.external.url')`
- [ ] Отключаемо через `config('analytics.external.enabled')`

**Приёмка фазы 8:** дашборд показывает реальные данные, события не теряются, внешний скрипт работает.

---
