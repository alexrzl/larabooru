# Фаза 7 — API v1 (JSON:API, Sanctum)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 7). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 7. API v1 (JSON:API, Sanctum)

#### 7.1. Аутентификация API
- [ ] Sanctum (`^4.3`): `/api/v1/auth/login`, `/logout`, `/tokens`
- [x] `EnsureApiAbility` — по abilities токена — сделано 2026-11-22: middleware `ability` через `tokenCan()`, сессия = полный доступ
- [ ] Rate limits: `api` (60/мин), `api-authenticated` (300/мин), `api-upload` (10/мин)

#### 7.2. Эндпоинты (JSON:API)
- [ ] `/api/v1/posts` — list (cursor), create, show, update, destroy, vote, favorite, flag, search
- [ ] `/api/v1/tags` — list, show, autocomplete, related
- [ ] `/api/v1/tag_aliases`, `/api/v1/tag_implications` — CRUD + approve/reject
- [ ] `/api/v1/artists`, `/api/v1/artists/{ulid}/urls`
- [ ] `/api/v1/comments`, `/api/v1/forum_topics`, `/api/v1/forum_posts`
- [ ] `/api/v1/pools` — CRUD + add/remove posts
- [ ] `/api/v1/notes` — CRUD + versions
- [x] `/api/v1/dmails` — сделано 2026-11-22: index/show (только свои треды, чужой → 404); store — не сделан
- [ ] `/api/v1/users` — list (admin), show, settings, blacklist
- [ ] `/api/v1/admin/*` — модерация, баны, job_tasks, analytics
- [ ] Все ответы — через `JsonApiResource` (Laravel 13), с `data.type`, `data.id`, `attributes`, `relationships`, `links`

#### 7.3. Документация
- [x] Scribe (`knuckleswtf/scribe`) — OpenAPI + HTML — **отложено**: установка требует `composer require` с сетью. Вместо этого создан живой каталог `docs/api-v1.md` (все реализованные эндпоинты, доступы, формат ответа, список тестов). Вернуться к Scribe при наличии сети.
- [ ] Группировка, примеры запросов/ответов (JSON:API)
- [ ] Публикация `/docs` (в prod — только для админа)

**Приёмка фазы 7:** все эндпоинты документированы, Postman-коллекция выгружена, форматы соответствуют JSON:API, тесты проверяют структуру ответа.

---
