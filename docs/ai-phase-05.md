# AI-фаза 5 — API Resources и FormRequests

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 5». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 5. API Resources и FormRequests

### 5.1. Resources ✅ (2026-11-16)
> **Для публичного API v1 использовать JSON:API ресурсы Laravel 13** (`JsonApiResource`) — они дают стандартизированный формат, sparse fieldsets, includes и правильные заголовки.
> Для внутренних Inertia-страниц можно использовать обычные `JsonResource`.
> **Связь с Actions/Services**: Resources не содержат бизнес-логики. Если для трансформации нужны вычисления — источник данных — сервис/action, а Resource только оборачивает результат.

> **Решение (2026-11-16):** класса `JsonApiResource` в Laravel 13 нет (проверено: в `Illuminate\Http\Resources\Json` только `JsonResource`, `ResourceCollection`, `AnonymousResourceCollection`, `ResourceResponse`, `PaginatedResourceResponse`), поэтому JSON:API-слой собран свой: `App\Http\Resources\JsonApi\{JsonApiResource, JsonApiCollection, JsonApiDocument}` — `data.type/id/attributes/relationships/links`, `included` с дедупликацией по `type:id`, sparse fieldsets (`?fields[type]=…`) и includes (`?include=…`), заголовок `Content-Type: application/vnd.api+json`. Один набор классов используется и для API v1 (`toResponse()` — JSON:API-документ), и для Inertia (`toArray()` — только атрибуты, TZ 10.1).

- [x] `UserResource`, `UserProfileResource` — `email` только самому пользователю и админам
- [x] `PostResource` (краткая: `ulid`, `preview_url`, `sample_url`, `width`, `height`, `rating`, `score`, `tags` (string[]), `is_favorited`, `file_ext`) и `PostDetailResource` (полная: + `source`, `file_size`, `md5`, `parent_id`, `has_children`, `favorites_count`, `files{original,preview,sample,frames}`, `tags` с категориями, `created_at`, `status`, `visibility`)
- [x] `TagResource` (`cached_related` — по `?include=related`/`?with_related=1`), `TagAliasResource`, `TagImplicationResource` (дополнительно к чек-листу)
- [x] `ArtistResource`, `ArtistUrlResource`
- [x] `CommentResource` (`ip_addr` только модераторам/админам)
- [x] `ForumTopicResource`, `ForumPostResource`
- [x] `PoolResource`, `PoolPostResource`
- [x] `NoteResource`
- [x] `DmailResource`, `DmailThreadResource`
- [x] `JobTaskResource` (`data` только стаффу)
- [x] `FlaggedPostResource`
- [x] `ModerationActionResource`
- [x] Вспомогательное: `App\Support\Media\MediaUrl` — URL медиа из `post_files`/`post_frames` (ADR-0019) через маршрут `media.show` (учитывает видимость, ADR-0020)

**Тесты батча A:** `tests/Feature/Api/JsonApiResourcesTest.php` — 10 тестов (структура JSON:API, `Content-Type`, sparse fieldsets, includes, медиа-URL, `cached_related` по запросу, видимость `email`, пагинация коллекции с `meta`/`links`, смоук «все 20 ресурсов строят документ»).

### 5.2. FormRequests ✅ (2026-11-16)
> **Решение (2026-11-16):** все 24 класса лежат в `app/Http/Requests/`. Валидация только по схеме раздела 4 (`source` — `max:255` под `varchar(255)`, `mimes` + `max` в КБ из `config/media.php`); нормализация имён тегов — в `prepareForValidation()` (`trim`, нижний регистр, пробелы → `_`, ADR-0010); способности берутся из существующих Policies (Фаза 2 разработчика, ADR-0018), новые Policies не создавались.
>
> Две особенности, которых нет в матрице прав напрямую:
> - **`UpdateCommentRequest`** — способность `delete`: в ADR-0018 есть только `comments.create` / `comments.delete` / `comments.moderate`, отдельного `comments.update` нет, поэтому правка комментария идёт через тот же круг, что удаление (автор или стафф);
> - **`StoreForumPostRequest`** — способность `create` у `ForumTopicPolicy`: политики для `forum_posts` нет, а право на ответ даёт `forum.create`.
>
> Геометрия заметок (`7.3`, ADR-0011) вынесена в правило `app/Rules/NoteGeometry.php`: `rectangle` (`x`,`y`,`w`,`h`, `x+w <= 1`, `y+h <= 1`), `point` (`x`,`y`), `polygon` (`points`, минимум 3 точки), `link` (`from`,`to`); координаты — числа 0…1.

- [x] `StorePostRequest`, `UpdatePostRequest`
- [x] `StoreTagRequest`, `UpdateTagRequest`
- [x] `StoreTagAliasRequest`, `UpdateTagAliasRequest`
- [x] `StoreTagImplicationRequest`, `UpdateTagImplicationRequest`
- [x] `StoreArtistRequest`, `UpdateArtistRequest`
- [x] `StoreCommentRequest`, `UpdateCommentRequest`
- [x] `StoreForumTopicRequest`, `StoreForumPostRequest`
- [x] `StorePoolRequest`, `UpdatePoolRequest`, `AddPostToPoolRequest`
- [x] `StoreNoteRequest`, `UpdateNoteRequest` (валидация `geometry` по `type` — по схеме разработчика)
- [x] `StoreDmailRequest`
- [x] `UpdateUserSettingsRequest`, `UpdateUserProfileRequest`
- [x] `VotePostRequest`
- [x] `StoreFlagRequest`

**Тесты батча B:** `tests/Feature/Api/FormRequestsTest.php` — 15 тестов (валидный/невалидный вход, нормализация имени тега, `x+w <= 1` и `polygon` с <3 точками, дубликат поста в пуле, авторизация: гость 403, автор/стафф, права модератора).

**Проверки батча B:** `php artisan test` — **225 passed** (1022 assertions) · PHPStan level 7 — 0 ошибок · `pint --test` — 334 файла.

**Приёмка фазы 5:** для каждого FormRequest — Pest-тест (валидный/невалидный вход). Для каждого Resource — снапшот-тест ответа (для JSON:API — проверить соответствие структуре `data.type`/`data.id`/`attributes`).

**Фаза 5 закрыта 2026-11-16** (5.1 + 5.2). Разблокированы отложенные пункты Фазы 4: `/api/v1/posts/search`, `/api/v1/tags/autocomplete`, `TagInput.svelte`.

---
