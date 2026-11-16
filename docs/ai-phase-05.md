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

### 5.2. FormRequests
- [ ] `StorePostRequest`, `UpdatePostRequest`
- [ ] `StoreTagRequest`, `UpdateTagRequest`
- [ ] `StoreTagAliasRequest`, `UpdateTagAliasRequest`
- [ ] `StoreTagImplicationRequest`, `UpdateTagImplicationRequest`
- [ ] `StoreArtistRequest`, `UpdateArtistRequest`
- [ ] `StoreCommentRequest`, `UpdateCommentRequest`
- [ ] `StoreForumTopicRequest`, `StoreForumPostRequest`
- [ ] `StorePoolRequest`, `UpdatePoolRequest`, `AddPostToPoolRequest`
- [ ] `StoreNoteRequest`, `UpdateNoteRequest` (валидация `geometry` по `type` — по схеме разработчика)
- [ ] `StoreDmailRequest`
- [ ] `UpdateUserSettingsRequest`, `UpdateUserProfileRequest`
- [ ] `VotePostRequest`
- [ ] `StoreFlagRequest`

**Приёмка фазы 5:** для каждого FormRequest — Pest-тест (валидный/невалидный вход). Для каждого Resource — снапшот-тест ответа (для JSON:API — проверить соответствие структуре `data.type`/`data.id`/`attributes`).

---
