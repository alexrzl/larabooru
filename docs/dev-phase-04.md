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
- [x] API `/api/v1/posts/search` с cursor-пагинацией (JSON:API) — **сделано 2026-11-17** (AI-Фаза 4.4): `Api\V1\PostSearchController` + `Api\SearchPostsRequest`, `Api\V1\TagAutocompleteController` + `Api\TagAutocompleteRequest`, каркас `routes/api.php`
- [x] Svelte `components/tags/TagInput.svelte` — **сделано в AI-Фазе 6** (батч B, 2026-11-17): компонент создан, есть на странице приёмки `/dev/ui-kit`; подключение в форме загрузки (`pages/posts/Create.svelte`) — AI-Фаза 7

**Тесты блока 4.1:** `tests/Feature/Search/{SearchVectorTriggerTest,PostSearchServiceTest,TagSearchScopeTest}.php` — 13 тестов (векторы всех 7 таблиц, стемминг русского, булева логика тегов, полнотекст с санитизацией, опечатки через pg_trgm).

#### 4.2. Кэш связанных тегов ✅ (2026-11-15)

- [x] `app/Services/Tags/RelatedTagsService.php`:
  - `compute(Tag, int $limit = 20): array` — top-N тегов, встречающихся вместе (`JOIN post_tag` дважды + `GROUP BY`/`ORDER BY shared DESC, post_count DESC`), только по активным неудалённым постам
  - `related()` — свежие `cached_related` из БД, иначе пересчёт; `refresh()` пишет `tags.cached_related` (jsonb) + `cached_related_expires_at` (TTL 24 ч) и ключ кэш-стора `tag:{id}:related` (TTL 1 ч); `invalidate()` обнуляет колонки и ключ
- [x] Job `RecomputeRelatedTagsJob` (`queue default`, `#[Tries(3)]`) — пересчитывает связанные теги для переданных `tagIds`
- [x] Событие `App\Events\PostTagsUpdated` + слушатель `App\Listeners\InvalidateRelatedTagsCache` (регистрация в `AppServiceProvider::configureEvents()`): синхронно сбрасывает кэш затронутых тегов (новые ∪ прежние) и ставит `RecomputeRelatedTagsJob` в очередь. Событие отправляет `PostObserver` при смене `tags_array` (в Фазе 6 — `UpdatePostTagsAction`)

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

#### 4.4. Кэш (Redis/database) ✅ (2026-11-15)

> **Решение:** Laravel-«теги кэша» не используются — они поддерживаются только redis/memcached, а локально `CACHE_STORE=database`. Ключи кэша формируются префиксами, как и требует ТЗ.

- [x] Ключи: `post:{id}`, `tag:{id}`, `user:{id}` (+ `post:{id}:counters`, `tag:{id}:related`)
- [x] `app/Repositories/PostRepository.php` — `findCached`, `findCachedByUlid`, `countersCached`, `invalidateCache`, `invalidateCounters`
- [x] `app/Repositories/TagRepository.php` (`findCached`, `findCachedByName`, `related`, `invalidateCache`) и `app/Repositories/UserRepository.php` (`findCached`, `invalidateCache`)
- [x] TTL: пост — 1 час (`TTL_POST`), тег — 1 час (`TTL_TAG`), счётчики — 5 минут (`TTL_COUNTERS`); связанные теги — 1 час (`RelatedTagsService::TTL`)
- [x] `PostObserver` сбрасывает кэш поста при `updated`/`deleted`/`restored`

**Тесты блока 4.3:** `tests/Feature/Cache/RelatedTagsCacheTest.php` — 9 тестов (порядок связанных тегов, кэш в колонке и сторе, истечение TTL, инвалидация по событию и через модель, job, кэш постов/тегов/пользователей, TTL-константы).

**Приёмка фазы 4:** ✅ поиск по тегам с булевой логикой работает (`PostSearchServiceTest`); полнотекст через `tsvector` возвращает релевантные результаты (`SearchVectorTriggerTest`, `PostSearchServiceTest`); счётчики обновляются автоматически (`CountersTest`); кэш инвалидируется (`RelatedTagsCacheTest`). **Осталось отложенным:** API `/api/v1/posts/search` — **закрыт 2026-11-17** (AI-Фаза 4.4); `TagInput.svelte` — **перенесён в AI-Фазу 6**.\n\n**Итог фазы 4:** `php artisan test` — **200 passed** (799 assertions), PHPStan 0, `pint --test` 283 файла.

---
