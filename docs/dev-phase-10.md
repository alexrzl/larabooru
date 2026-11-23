# Фаза 10 — Оптимизация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 10). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 10. Оптимизация

- [x] `EXPLAIN ANALYZE` для тяжёлых запросов (list постов с тегами, поиск, дашборд) — сделано 2026-11-23: тест `IndexesAndPlansTest` проверяет планы (при `enable_seqscan=off`) — список постов идёт через `posts_status_created_at_index`, фильтр по тегам — `posts_tags_array_gin`, полнотекст — `posts_search_vector_gin`
- [x] GIN на все `search_vector`, `tags_array` — проверено 2026-11-23: `posts/tags/comments.search_vector`, `posts.tags_array`, `user_blacklisted_tags.tags` (тест сверяет `pg_indexes.indexdef`)
- [x] B-tree `posts(status, created_at DESC)` — проверено: индекс есть и используется в плане списка постов
- [x] B-tree `posts(user_id)`, `comments(post_id, created_at DESC)`, `dmails(to_id, has_seen)` — проверено тестом по определениям индексов
- [x] BRIN `analytics_events(created_at)` — проверено: `USING brin (created_at)`
- [x] Unique `posts(md5)`, `tags(name)`, `tags(slug)` — проверено, плюс `favorites(user_id, post_id)` и `post_votes(user_id, post_id)`
- [x] `Cache::remember()` для топ-тегов, счётчиков, related — сделано: репозитории (`PostRepository`, `TagRepository`, `UserRepository`) и `RelatedTagsService` уже кэшируют; добавлен кэш топ-20 тегов на дашборде (`analytics:top-tags`, 5 минут)
- [x] `Model::preventLazyLoading()` в dev — сделано 2026-11-23: `config/performance.php` (`PREVENT_LAZY_LOADING`, по умолчанию local) + `preventAccessingMissingAttributes`
- [x] `DB::listen()` — лог медленных запросов в dev — сделано: порог `SLOW_QUERY_MS` (200 мс), пишем `Log::warning` с SQL и временем
- [x] `with()` / `withCount()` — избегать N+1 — проверено 2026-11-23: тест `LazyLoadingTest` включает `preventLazyLoading` и проходит публичные, личные и админские страницы без нарушений
- [x] CDN-заголовки `/media/*` (Cache-Control: max-age=1 год) — уже было: `MediaController` отдаёт `public, max-age=31536000, immutable` для публичных постов
- [x] Lazy-loading изображений в сетке — уже было: `PostCard.svelte` использует `loading={eager ? 'eager' : 'lazy'}` и `decoding="async"`

**Приёмка фазы 10:** list постов < 300ms (10k постов), дашборд < 1s.

---
