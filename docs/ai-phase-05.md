# AI-фаза 5 — API Resources и FormRequests

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 5». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 5. API Resources и FormRequests

### 5.1. Resources
> **Для публичного API v1 использовать JSON:API ресурсы Laravel 13** (`JsonApiResource`) — они дают стандартизированный формат, sparse fieldsets, includes и правильные заголовки.
> Для внутренних Inertia-страниц можно использовать обычные `JsonResource`.
> **Связь с Actions/Services**: Resources не содержат бизнес-логики. Если для трансформации нужны вычисления — источник данных — сервис/action, а Resource только оборачивает результат.

- [ ] `UserResource`, `UserProfileResource`
- [ ] `PostResource` (JSON:API, краткая) и `PostDetailResource` (JSON:API, полная)
- [ ] `TagResource`, `TagAliasResource`
- [ ] `ArtistResource`, `ArtistUrlResource`
- [ ] `CommentResource`
- [ ] `ForumTopicResource`, `ForumPostResource`
- [ ] `PoolResource`, `PoolPostResource`
- [ ] `NoteResource`
- [ ] `DmailResource`, `DmailThreadResource`
- [ ] `JobTaskResource`
- [ ] `FlaggedPostResource`
- [ ] `ModerationActionResource`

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
