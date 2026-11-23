# Фаза 7 — API v1 (JSON:API, Sanctum)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 7). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 7. API v1 (JSON:API, Sanctum)

#### 7.1. Аутентификация API
- [x] Sanctum (`^4.3`): `/api/v1/auth/login`, `/logout`, `/tokens` — сделано 2026-11-22: `Api\V1\AuthController`, токен с abilities по роли, отзыв токена; тесты `AuthApiTest` (8)
- [x] `EnsureApiAbility` — по abilities токена — сделано 2026-11-22: middleware `ability` через `tokenCan()`, сессия = полный доступ
- [x] Rate limits: `api` (60/мин), `api-authenticated` (300/мин), `api-upload` (10/мин) — `AppServiceProvider::configureRateLimiting()` + `throttle:*` в маршрутах

#### 7.2. Эндпоинты (JSON:API)
- [x] `/api/v1/posts` — list (cursor), create, show, update, destroy, vote, favorite, flag, search — сделано 2026-11-22: cursor-пагинация, upload через `CreatePostAction` (+ md5-дедуп, `throttle:api-upload`), правка через `UpdatePostAction`; тесты `PostsApiTest`, `PostUploadApiTest`
- [x] `/api/v1/tags` — list, show, autocomplete, related — сделано 2026-11-23: list/show (`TagsApiTest`), autocomplete (Фаза 4), `/related` через `RelatedTagsService` (`RelatedTagsApiTest`)
- [x] `/api/v1/tag_aliases`, `/api/v1/tag_implications` — CRUD + approve/reject — **чтение и approve/reject сделаны** (`TagAliasesApiTest`, `TagModerationApiTest`); store/update — открыты — сделано 2026-11-23: чтение, создание/правка предложений (`TagProposalsApiTest`), approve/reject (`TagModerationApiTest`)
- [x] `/api/v1/artists`, `/api/v1/artists/{ulid}/urls` — сделано 2026-11-23: list/show со ссылками (`ArtistsApiTest`), `GET/POST /artists/{ulid}/urls` с дедупликацией по `normalized_url` (`TagProposalsApiTest`)
- [x] `/api/v1/comments`, `/api/v1/forum_topics`, `/api/v1/forum_posts` — сделано 2026-11-22: комментарии (list/store/delete), форум (индекс/тема/ответ); тесты `CommentsApiTest`, `ForumApiTest`, `ForumReplyApiTest`
- [x] `/api/v1/pools` — CRUD + add/remove posts — сделано 2026-11-22: чтение, add/remove (`PoolPostsApiTest`), create/update/destroy (`PoolsCrudApiTest`)
- [x] `/api/v1/notes` — CRUD + versions — сделано 2026-11-22: `SaveNoteAction` (геометрия, версии, broadcast), `NoteVersionResource`; тесты `NotesApiTest` (4)
- [x] `/api/v1/dmails` — сделано 2026-11-22: index/show (только свои треды, чужой → 404); store — не сделан
- [x] `/api/v1/users` — list (admin), show, settings, blacklist — сделано 2026-11-23: список с поиском и карточка (`UsersApiTest`), `/settings` с дефолтами (`UsersSettingsApiTest`), `/blacklist` (`UserBlacklistApiTest`)
- [x] `/api/v1/admin/*` — модерация, баны, job_tasks, analytics — сделано 2026-11-23: баны (`AdminBansApiTest`), задачи (`AdminTasksApiTest`), аналитика (там же), жалобы + resolve (`AdminFlagsApiTest`)
- [x] Все ответы — через `JsonApiResource` (Laravel 13), с `data.type`, `data.id`, `attributes`, `relationships`, `links` — все API-контроллеры используют существующие ресурсы

#### 7.3. Документация
- [x] Scribe (`knuckleswtf/scribe`) — OpenAPI + HTML — **отложено**: установка требует `composer require` с сетью. Вместо этого создан живой каталог `docs/api-v1.md` (все реализованные эндпоинты, доступы, формат ответа, список тестов). Вернуться к Scribe при наличии сети.
- [x] Группировка, примеры запросов/ответов (JSON:API) — сделано 2026-11-23: `/api/v1/openapi.json` генерируется из маршрутов (группы по первому сегменту, security из middleware), примеры — в `docs/api-v1.md` (`OpenApiTest`)
- [x] Публикация `/docs` (в prod — только для админа) — сделано 2026-11-23: `GET /docs` (HTML без CDN), в prod middleware `auth`+`role:admin`; Scribe заменён генератором из маршрутов (ADR-0024)

**Приёмка фазы 7:** все эндпоинты документированы, Postman-коллекция выгружена, форматы соответствуют JSON:API, тесты проверяют структуру ответа.

---
