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

#### 4.3. Счётчики ✅ (2026-11-15)

> **Семантика (зафиксирована):** `tags.post_count` — неудалённые посты со статусом `active`; `tags.safe_post_count` — из них с рейтингом `safe`; `pools.post_count` — неудалённые посты в пуле; `posts.score` — сумма `post_votes.score`; `posts.favorites_count` — число избранного. Счётчики считает агрегатный SQL (`CountersService`), не PHP.

- [x] `Tag::post_count` / `safe_post_count` — `PostObserver` (`created`/`updated`/`deleted`/`forceDeleted`/`restored`): пересчёт затронутых тегов (текущий `tags_array` ∪ прежний — на смену набора тегов, рейтинга, статуса)
- [x] `Pool::post_count` — `PoolObserver` (`saved`). **Оговорка:** `attach`/`detach` в Laravel 13 не вызывают событий моделей, поэтому после изменения состава пула счётчик пересчитывают Actions Фазы 6 через `CountersService::recomputePools()`, а расхождения выравнивает ночной job (покрыто тестом)
- [x] `Post::score` / `favorites_count` — `PostVoteObserver` и `FavoriteObserver` (`saved`/`created`/`deleted`)
- [x] Ночной `RecomputeAllCountersJob` (`queue default`, `#[Tries(3)]`) + расписание `Schedule::job(...)->dailyAt('04:00')->withoutOverlapping()` в `routes/console.php`
- [x] Наблюдатели зарегистрированы атрибутом `#[ObservedBy([...])]` на моделях `Post`, `Pool`, `PostVote`, `Favorite`
- [x] Общий сервис `app/Services/Counters/CountersService.php` (`recomputeTags`/`recomputePools`/`recomputePosts`/`recomputeAll`) — используется наблюдателями, job'ом и (с Фазы 6) Actions

**Ограничения (осознанные):** массовые операции через query builder (`Model::query()->delete()`, `update()`) не вызывают события моделей — такие расхождения устраняет ночной job.

**Тесты блока 4.2:** `tests/Feature/Counters/CountersTest.php` — 8 тестов (active/safe-семантика, смена статуса/рейтинга/тегов, soft delete и restore, голоса, избранное, пул, восстановление счётчиков job'ом, наличие расписания).

#### 4.4. Redis-кэш
- [ ] Cache tags: `post:{id}`, `tag:{id}`, `user:{id}`
- [ ] `PostRepository` — `findCached`, `invalidateCache`
- [ ] TTL: пост — 1 час, тег — 1 час, счётчики — 5 минут

**Приёмка фазы 4:** поиск по тегам с булевой логикой работает; полнотекст через `tsvector` возвращает релевантные результаты; счётчики обновляются автоматически; кэш инвалидируется.

---
