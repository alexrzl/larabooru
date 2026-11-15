# Фаза 4 — Поиск и кэширование (PostgreSQL)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 4). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 4. Поиск и кэширование (PostgreSQL)

#### 4.1. Полнотекстовый поиск ✅ (2026-11-15, кроме API/UI)

> **Словари (решение 2026-11-15):** `simple` — для тегов и латиницы (`posts.tags_string`, `posts.source`, `tags.name`/`slug`); `russian` — для русскоязычных текстов (`comments.body`, `forum_topics.title`, `forum_posts.body`, `pools.name`/`description`, `notes.body`). Причина: стемминг русского улучшает поиск по фразам, а теги — латиница, где стемминг лишний.

- [x] Функция PostgreSQL `update_post_search_vector()` — `setweight(to_tsvector('simple', tags_string), 'A') || setweight(to_tsvector('simple', source), 'B')`
- [x] Триггер `posts_search_vector_trigger` (BEFORE INSERT OR UPDATE) — создан в AI-Фазе 2, тело функции заполнено в миграции `2026_11_15_120000_implement_search_vector_functions.php`
- [x] Аналогичные триггеры/функции для `comments`, `forum_topics`, `forum_posts`, `pools`, `notes`, `tags` — 7 функций заполнены, `down()` возвращает заглушки
- [x] GIN-индексы на все `search_vector` — **уже были** в AI-Фазе 2 (`*_search_vector_gin` на 7 таблицах), проверено запросом к `pg_indexes`
- [x] `CREATE EXTENSION pg_trgm` — включено в миграцию (идемпотентно) + GIN trgm-индекс `tags_name_trgm_gin` на `tags.name` для оператора `%`
- [x] `app/Services/Search/PostSearchService.php`:
  - `searchByTags(array $tags)` — `tags_array @> ?::text[]` (обязательные) и `NOT (tags_array && ?::text[])` (исключённые)
  - Булева логика: `-тег` — исключить, `+тег` и `тег` — обязательны (AND); нормализация (`mb_strtolower`, пробелы → `_`)
  - `searchFulltext(string $query)` — `search_vector @@ to_tsquery('simple', ?)` с префиксными термами и санитизацией ввода (`App\Support\Postgres\TsQuery`)
  - `searchCombined(...)` — теги + полнотекст; базовый запрос — `active()` + `listed()` (ADR-0020)
- [x] `Tag::scopeSearch()` — реализован (префиксный `tsquery` по `search_vector` + `pg_trgm` `%` для опечаток, фильтр по категории, порядок «точное совпадение → `post_count`»); см. `docs/pseudocode/Tag/search.md`
- [ ] API `/api/v1/posts/search` с cursor-пагинацией (JSON:API) — **отложено до AI-Фазы 5** (нужны `PostResource`/`TagResource`)
- [ ] Svelte `components/tags/TagInput.svelte` — **отложено до AI-Фазы 5** (зависит от `/api/v1/tags/autocomplete`)

**Тесты блока 4.1:** `tests/Feature/Search/{SearchVectorTriggerTest,PostSearchServiceTest,TagSearchScopeTest}.php` — 13 тестов (векторы всех 7 таблиц, стемминг русского, булева логика тегов, полнотекст с санитизацией, опечатки через pg_trgm).

#### 4.2. Кэш связанных тегов
- [ ] `app/Services/Tags/RelatedTagsService.php`:
  - `compute(Tag $tag): array` — top N тегов, часто встречающихся вместе (через `JOIN post_tag` с `GROUP BY` + `HAVING COUNT`)
  - Запись в `tags.cached_related` (jsonb) + `cached_related_expires_at`
- [ ] Job `RecomputeRelatedTagsJob` — вызывается при обновлении постов
- [ ] Listener на `PostTagsUpdated` — сбрасывает кэш затронутых тегов

#### 4.3. Счётчики
- [ ] `Tag::post_count` / `safe_post_count` — через `PostObserver`
- [ ] `Pool::post_count` — через observer
- [ ] `Post::score` / `favorites_count` — через `PostVoteObserver`, `FavoriteObserver`
- [ ] Ночной Job `RecomputeAllCountersJob`

#### 4.4. Redis-кэш
- [ ] Cache tags: `post:{id}`, `tag:{id}`, `user:{id}`
- [ ] `PostRepository` — `findCached`, `invalidateCache`
- [ ] TTL: пост — 1 час, тег — 1 час, счётчики — 5 минут

**Приёмка фазы 4:** поиск по тегам с булевой логикой работает; полнотекст через `tsvector` возвращает релевантные результаты; счётчики обновляются автоматически; кэш инвалидируется.

---
