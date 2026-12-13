# API v1 — каталог эндпоинтов

> Живой каталог реализованных маршрутов (Фаза 7). Полная OpenAPI-спецификация и HTML
> `/docs` через `knuckleswtf/scribe` — отложены: установка требует `composer require`
> с сетью (см. `docs/dev-phase-07.md`, «Scribe»). Ниже — контракт, по которому уже
> работают тесты (`tests/Feature/Api/*`).

## Аутентификация

| Метод | Путь | Доступ | Ответ |
|---|---|---|---|
| POST | `/api/v1/auth/login` | публично, `throttle:api` | 201 `{token, token_type, abilities, user}` |
| GET | `/api/v1/auth/tokens` | токен | список своих токенов |
| POST | `/api/v1/auth/logout` | токен | 200, текущий токен отозван |

Токен передаётся заголовком `Authorization: Bearer <token>`. Abilities: `posts.read`,
`posts.write`, `tags.write`, `notes.write`, `dmail`, `admin` (последняя — только стаффу).
Лимиты: `api` — 60/мин по IP, `api-authenticated` — 300/мин, `api-upload` — 10/мин.

При `API_PUBLIC_READ=false` **всё чтение** (`GET` по `/api/v1/*`) требует любой валидный
токен Sanctum (ability не важна); без токена — 401. Флаг проверяется в
`App\Http\Middleware\EnsureApiReadAccess`, который стоит в группе `api`, поэтому закрывает
не только три «поисковых» эндпоинта, а все read-маршруты.

## Посты

| Метод | Путь | Доступ | Примечание |
|---|---|---|---|
| GET | `/api/v1/posts` | публично | `tags` — как в вебе: пробел = «И», `-тег` исключает, алиасы разворачиваются; `rating` ∈ `safe/questionable/explicit`, `period` ∈ `week/month`, `sort` ∈ `id/score`, мусор → **422**; cursor-пагинация (`meta.next_cursor`) |
| GET | `/api/v1/posts/{ulid}` | публично | видимость — `PostPolicy::view`, как в вебе: автор видит свой пост в любом статусе, гость — только `safe`; существующий скрытый → **403** (решение 2026-12-13), несуществующий → 404; в detail есть `downloads_count` (ADR-0025) |
| POST | `/api/v1/posts` | `posts.write`, `api-upload` | multipart `file` + `tags`, `rating`; md5-дубль → 422 |
| PATCH | `/api/v1/posts/{ulid}` | `posts.write` + политика | теги через единую точку, `rating`/`visibility`/`source` |
| DELETE | `/api/v1/posts/{ulid}` | `posts.write` + политика | 204; тело как в вебе — `family_action` (`keep`/`reparent`), `new_parent_ulid`, `pool_actions[]`; без тела дети отделяются, пулы остаются |
| POST/DELETE | `/api/v1/posts/{ulid}/vote` | `posts.write` | свой/повторный → 422; возвращает `score` |
| POST/DELETE | `/api/v1/posts/{ulid}/favorite` | `posts.write` | `is_favorited`, `favorites_count` |
| POST | `/api/v1/posts/{ulid}/flag` | `posts.write` | жалоба → `moderation.queue` + автофлаг |
| POST | `/api/v1/posts/search` | публично (`api.public_read`) | полнотекстовый поиск (Фаза 4) |

## Теги

| Метод | Путь | Доступ | Примечание |
|---|---|---|---|
| GET | `/api/v1/tags` | публично | `q` (поиск), `category`, пагинация |
| GET | `/api/v1/tags/{slug}` | публично | карточка тега |
| GET | `/api/v1/tags/autocomplete` | публично | подсказки (Фаза 4) |
| GET | `/api/v1/tag-aliases` | публично | **только одобренные** |
| GET | `/api/v1/tag-implications` | публично | **только одобренные** |
| POST | `/api/v1/tag-aliases/{id}/approve` | `admin` | снимает `is_pending`, job переименования |
| DELETE | `/api/v1/tag-aliases/{id}` | `admin` | отклонение |
| POST | `/api/v1/tag-implications/{id}/approve` | `admin` | применение импликации |
| DELETE | `/api/v1/tag-implications/{id}` | `admin` | отклонение |

## Остальные разделы

| Метод | Путь | Доступ | Примечание |
|---|---|---|---|
| GET | `/api/v1/posts/{ulid}/comments` | публично | комментарии поста |
| POST | `/api/v1/posts/{ulid}/comments` | `posts.write` | broadcast `CommentPosted` |
| DELETE | `/api/v1/comments/{ulid}` | политика `delete` | 204 |
| GET | `/api/v1/posts/{ulid}/notes` | публично | активные заметки |
| POST | `/api/v1/posts/{ulid}/notes` | `notes.write` | геометрия + версия 1 |
| PATCH/DELETE | `/api/v1/notes/{ulid}` | политика | правка инкрементит версию |
| GET | `/api/v1/notes/{ulid}/versions` | публично | история версий |
| GET | `/api/v1/dmails` | `dmail` | только свои треды, `unread` картой |
| GET | `/api/v1/dmails/{ulid}` | `dmail` | участник; чужой → 404 |
| GET | `/api/v1/forum_topics` | публично | закреплённые сверху |
| GET | `/api/v1/forum_topics/{ulid}` | публично | тема + ответы |
| GET | `/api/v1/pools` | публично | список пулов |
| GET | `/api/v1/pools/{ulid}` | публично | пул + посты по `sequence` |
| GET | `/api/v1/artists` | публично | поиск `q` по имени |
| GET | `/api/v1/artists/{ulid}` | публично | карточка + ссылки |
| GET | `/api/v1/users` | `admin` | поиск по имени/handle/e-mail |
| GET | `/api/v1/users/{id}` | `admin` | карточка (роли, бан) |

## Формат ответа

**Плоский JSON, не JSON:API** — осознанное отклонение от ADR-0009 (решение владельца
**D-6**, ревью 2026-11-28, замечание B18). Зафиксировано в [ADR-0024](adr/0024-api-v1-format-deviation.md);
миграция на `JsonApiCollection` — отдельной задачей.

- Одиночный ресурс: `{ "data": { …поля… } }`; список: `{ "data": [ … ] }`.
- Поля — через `App\Http\Resources\JsonApi\*` (TZ_DEVELOPER.md 7.3): `id`/`ulid`,
  поля ресурса; связи — через `?include=` там, где у ресурса объявлены relationships.
- `id` поста — числовой (канонический адрес публичного поста, гибрид D-1); непубличные
  адресуются только ULID, поэтому API-эндпоинты, принимающие пост, используют `{ulid}`.
- Ошибки — стандартный Laravel JSON (`message`, `errors`), 401 без токена,
  403 без ability. По умолчанию скрытые сущности отдают 404 (ADR-0020), но
  `GET /api/v1/posts/{ulid}` — **403**, как в вебе (решение владельца 2026-12-13,
  шаг 5 ревью бэкенда).
  Валидация — 422 с `errors` по полям; лимиты — 429 с `Retry-After`.

### Пагинация

| Список | Тип | Ответ |
|---|---|---|
| `GET /api/v1/posts` | **cursor** | `meta: {per_page, next_cursor, prev_cursor}`, `links.next` |
| `GET /api/v1/posts/{ulid}/comments` | **cursor** | `meta: {per_page, next_cursor, has_more}`, `links.next` |
| `tags`, `tag-aliases`, `tag-implications`, `dmails`, `users`, `admin/*`, `pools`, `artists`, `forum_topics` | offset | `data` + `meta`/`links` Laravel-пагинатора |

Курсор передаётся как `?cursor=…` (URL из `links.next`). Курсорные списки
**детерминированы**: `posts?sort=score` сортирует `score DESC, id DESC` (§3.6 ревью
2026-11-28), поэтому между страницами нет потерь и дублей.

### Версионирование и маршруты

Весь API объявлен одной группой `Route::prefix('v1')` (`routes/api.php`, B8); порядок
«статические пути (`posts/search`, `tags/autocomplete`) до динамических» сохраняется.
Спецификация — `GET /api/v1/openapi.json`; HTML-каталог — `/docs`.

## Тесты

`tests/Feature/Api/`: `AuthApiTest` (8), `PostsApiTest` (7), `ApiPostParityTest` (6), `PostUploadApiTest` (4),
`TagsApiTest` (4), `TagAliasesApiTest` (3), `TagModerationApiTest` (4),
`DmailsApiTest` (4), `CommentsApiTest` (4), `NotesApiTest` (4), `ForumApiTest` (3),
`PoolsApiTest` (3), `ArtistsApiTest` (3), `UsersApiTest` (3).
