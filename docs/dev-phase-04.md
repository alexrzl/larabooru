# Фаза 4 — Поиск и кэширование (PostgreSQL)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 4). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 4. Поиск и кэширование (PostgreSQL)

#### 4.1. Полнотекстовый поиск
- [ ] Функция PostgreSQL `update_post_search_vector()` — формирует `search_vector` из `tags_string` + `source` (вес A — теги, вес B — source)
- [ ] Триггер `posts_search_vector_trigger` (BEFORE INSERT OR UPDATE)
- [ ] Аналогичные триггеры для `comments`, `forum_topics`, `forum_posts`, `pools`, `notes`, `tags`
- [ ] GIN-индексы на все `search_vector`
- [ ] Опционально: `CREATE EXTENSION pg_trgm;` для нечёткого поиска тегов (similarity)
- [ ] `app/Services/Search/PostSearchService.php`:
  - `searchByTags(array $tags)` — построение запроса по `tags_array` с операторами `@>` (содержит) и `&&` (пересекается)
  - Поддержка булевой логики тегов (`+` обязательно, `-` исключить) через `tags_array @> ARRAY[...]` и `NOT tags_array && ARRAY[...]`
  - `searchFulltext(string $query)` — `to_tsvector @@ to_tsquery`
  - `searchCombined(...)` — комбинированный поиск
- [ ] API `/api/v1/posts/search` с cursor-пагинацией (JSON:API)
- [ ] Svelte `components/tags/TagInput.svelte` — автодополнение через `/api/v1/tags/autocomplete` (debounce 200ms), endpoint использует `pg_trgm` similarity для опечаток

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
