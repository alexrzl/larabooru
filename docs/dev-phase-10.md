# Фаза 10 — Оптимизация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 10). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 10. Оптимизация

- [ ] `EXPLAIN ANALYZE` для тяжёлых запросов (list постов с тегами, поиск, дашборд)
- [ ] GIN на все `search_vector`, `tags_array`
- [ ] B-tree `posts(status, created_at DESC)`
- [ ] B-tree `posts(user_id)`, `comments(post_id, created_at DESC)`, `dmails(to_id, has_seen)`
- [ ] BRIN `analytics_events(created_at)`
- [ ] Unique `posts(md5)`, `tags(name)`, `tags(slug)`
- [ ] `Cache::remember()` для топ-тегов, счётчиков, related
- [ ] `Model::preventLazyLoading()` в dev
- [ ] `DB::listen()` — лог медленных запросов в dev
- [ ] `with()` / `withCount()` — избегать N+1
- [ ] CDN-заголовки `/media/*` (Cache-Control: max-age=1 год)
- [ ] Lazy-loading изображений в сетке

**Приёмка фазы 10:** list постов < 300ms (10k постов), дашборд < 1s.

---
