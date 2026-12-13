# План волны 32 — шаг 5 ревью бэкенда (B5 + B6)

> Источник: `docs/review-2026-12-12-backend.md`, шаг 5.
> Цель: у веба и API **один слой запросов и видимости**, а `API_PUBLIC_READ=false`
> действительно закрывает чтение. Формат ответов API не меняется (ADR-0024).

## 1. Что сейчас расходится

| Место | Веб | API v1 |
|---|---|---|
| `GET /posts` | `parseTagList` + `searchByTags` (И, `-тег`), `active()->listed()`, `guestSafe`, `rating` по белому списку, `period`/`sort` | `tags_array &&` (это **ИЛИ**, а не И), хардкод `active+public`, `rating` без проверки, `period` нет |
| `GET /posts/{ulid}` | `PostPolicy::view` (гость — только `safe`; автор видит свой `private`/`unlisted`/`pending`; стафф — любой) | хардкод `active+public` + «гость только safe» — автор **не видит через API свой** `private`/`unlisted` |
| `DELETE /posts/{ulid}` | `DeletePostAction` + `DeletePostRequest`: судьба детей (`keep`/`reparent`), действия по пулам | своя транзакция: дети отделяются, пулы не трогаются, тела нет |
| `API_PUBLIC_READ=false` | — | закрывает только `posts/search`, `tags/autocomplete`, `tags/resolve` |

## 2. Шаги

### 5.1. Поиск — общий сервис (B5)

`Api/V1/PostController::index`:

1. `$tags = $search->parseTagList((string) $request->query('tags', ''))` — тот же разбор, что у веба (И, `-тег`).
2. База: `$tags === [] ? Post::query()->active()->listed() : $search->searchByTags($tags)`.
3. `->guestSafe($request->user())` — остаётся (лента публичная; `private`/`pending` в неё не попадают, как и в вебе).
4. `->byPeriod($query, $period)` — поддержать `?period=day|week|month` (паритет с вебом).
5. `rating` — только `safe|questionable|explicit`, иначе **422** (валидация в `SearchPostsRequest`, который уже общий для веба и `GET /api/v1/posts`).
6. `sort` — только `id|score` (422 на мусор), tie-breaker `id` остаётся.

`SearchPostsRequest` дополняется правилами `rating`, `sort`, `period` (`in:`); веб их уже нормализует в `filters()`, поэтому поведение веба не меняется, а API перестаёт молча игнорировать мусор.

### 5.2. Видимость — политика (B5)

`Api/V1/PostController::show`:

- проверка через `Gate::forUser($request->user())->denies('view', $post)` → **404** (API не раскрывает существование скрытого поста; веб, по решению волны 29, отдаёт 403 — расхождение осознанное и документируется в `docs/api-v1.md`);
- следствие: автор и стафф видят через API то же, что в вебе; гость по-прежнему только `safe`+`public`+`active`.

Лента (`index`) остаётся публичной: скрытые посты в неё не попадают ни у веба, ни у API.

### 5.3. Удаление — `DeletePostAction` (B5)

`Api/V1/PostController::destroy` перестаёт дублировать транзакцию:

- принимает те же поля, что веб (`DeletePostRequest`): `family_action` (`keep|reparent`), `new_parent_ulid`, `pool_actions[]`;
- вызывает `DeletePostAction::execute($user, $post, $familyAction, $newParentUlid, $poolActions)`;
- без тела — прежнее поведение (дети отделяются, пулы остаются), т.е. обратная совместимость.

Контракт `DELETE /api/v1/posts/{ulid}` в `docs/api-v1.md` дополняется телом (опционально).

### 5.4. `API_PUBLIC_READ` — честный флаг (B6)

В `routes/api.php` чтение выносится в одну группу:

```php
$read = config('api.public_read')
    ? ['throttle:api']
    : ['auth:sanctum', 'not-banned', 'throttle:api'];
```

Под неё попадают **все** read-маршруты: `posts`, `posts/{ulid}`, `posts/{ulid}/comments`, `tags`, `tags/{slug}`, `tags/{slug}/related`, `tag-aliases`, `tag-implications`, `notes`, `notes/{ulid}/versions`, `forum_topics`, `forum_topics/{ulid}`, `pools`, `pools/{ulid}`, `artists` (+urls), `openapi.json`.

Токен без специальных ability (любой `auth:sanctum`) даёт чтение — как и остальные публичные read сейчас; ability `posts.write`/`admin` для чтения не требуются.

## 3. Файлы

- `routes/api.php` — группы чтения + `$read`;
- `app/Http/Controllers/Api/V1/PostController.php` — `index`, `show`, `destroy`;
- `app/Http/Requests/SearchPostsRequest.php` — правила `rating`/`sort`/`period`;
- `app/Http/Requests/DeletePostRequest.php` — переиспользуется как есть (проверить `authorize()` для API-пользователя);
- тесты: новый `tests/Feature/Api/ApiPostParityTest.php` (теги И и `-тег`, мусорный `rating` → 422, автор видит свой `private`/`unlisted`, чужой/гость → 404, `destroy` с `reparent`/пулами и без тела), новый `tests/Feature/Api/ApiPublicReadTest.php` (при `false` — 401 на все read, с токеном — 200; при `true` — 200);
- доки: `docs/api-v1.md` (семантика `tags`, `period`, тело `DELETE`, чтение под флагом), `docs/review-2026-12-12-backend.md` (статус шага 5), `docs/PROGRESS.md`.

## 4. Гейты

Pest полный, PHPStan L7, Pint, переводы, `vp check`/Prettier (фронт не меняется).
Живая проверка на стенде: `GET /api/v1/posts?tags=a -b` совпадает с вебом; автор видит свой `private` через API; `DELETE` с `new_parent_ulid` переводит детей; временно `API_PUBLIC_READ=false` — гость получает 401 на чтение, с токеном — 200 (после проверки флаг вернуть).

## 5. Открытые вопросы (нужно решение владельца)

1. **404 или 403 для скрытого поста в API?** Предлагаю 404 (не раскрывать существование), как сейчас в API; веб оставляет 403.
2. **Расширять `DELETE /api/v1/posts/{ulid}` телом** (паритет с вебом) или оставить только «дети отделяются, пулы остаются»? Предлагаю расширить — иначе API не может то же, что веб.
3. **`API_PUBLIC_READ=false`**: любой валидный токен или отдельная ability `read`? Предлагаю любой (не менять модель токенов).
