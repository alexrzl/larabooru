# План волны 32 — шаг 5 ревью бэкенда (B5 + B6)

> Источник: `docs/review-2026-12-12-backend.md`, шаг 5.
> Цель: у веба и API **один слой запросов и видимости**, а `API_PUBLIC_READ=false`
> действительно закрывает чтение. Формат ответов API не меняется (ADR-0024).

## 1. Что сейчас расходится

| Место | Веб | API v1 |
|---|---|---|
| `GET /posts` | `parseTagList` + `searchByTags` (И, `-тег`), `active()->listed()`, `guestSafe`, `rating` по белому списку, `period`/`sort` | `tags_array &&` (это **ИЛИ**, а не И), хардкод `active+public`, `rating` без проверки, `period` нет |
| `GET /posts/{ulid}` | `PostPolicy::view` (гость — только `safe`; автор видит свой `private`/`unlisted`/`pending`; стафф — любой), скрытый → 403 | хардкод `active+public` + «гость только safe», автор **не видит через API свой** `private`/`unlisted` |
| `DELETE /posts/{ulid}` | `DeletePostAction` + `DeletePostRequest`: судьба детей (`keep`/`reparent`), действия по пулам | своя транзакция: дети отделяются, пулы не трогаются, тела нет |
| `API_PUBLIC_READ=false` | — | фактически уже закрывает всё чтение (`EnsureApiReadAccess` в группе `api`, С8 от 2026-11-23); в `routes/api.php` под флагом только три «поисковых» — отсюда ложное впечатление ревью |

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

- проверка через `Gate::authorize('view', $post)` → **403** на существующий скрытый пост
  (решение владельца 2026-12-13: как в вебе; несуществующий — по-прежнему 404);
- следствие: автор и стафф видят через API то же, что в вебе; гость по-прежнему только `safe`+`public`+`active`.

Лента (`index`) остаётся публичной: скрытые посты в неё не попадают ни у веба, ни у API.

### 5.3. Удаление — `DeletePostAction` (B5)

`Api/V1/PostController::destroy` перестаёт дублировать транзакцию:

- принимает те же поля, что веб (`DeletePostRequest`): `family_action` (`keep|reparent`), `new_parent_ulid`, `pool_actions[]`;
- вызывает `DeletePostAction::execute($user, $post, $familyAction, $newParentUlid, $poolActions)`;
- без тела — прежнее поведение (дети отделяются, пулы остаются), т.е. обратная совместимость.

Контракт `DELETE /api/v1/posts/{ulid}` в `docs/api-v1.md` дополняется телом (опционально).

### 5.4. `API_PUBLIC_READ` — честный флаг (B6) — уже работает

Проверка показала: флаг закрывает всё чтение ещё с С8 пост-ревью 2026-11-23.
`App\Http\Middleware\EnsureApiReadAccess` добавлен в **группу `api`** (`bootstrap/app.php`),
пропускает `GET` при `api.public_read = true` и требует `$request->user()` (его ставит
`ResolveOptionalApiUser`, который идёт раньше) при `false`; без токена — 401.
В `routes/api.php` под флагом три «поисковых» маршрута — поэтому чтение `routes/api.php`
без `bootstrap/app.php` даёт ложное впечатление «флаг закрывает три эндпоинта».

Остаётся: расширить тест на все read-маршруты (сейчас в `ApiVisibilityTest` проверены
`posts` и `pools`) и дописать это в `docs/api-v1.md`.

## 3. Файлы

- `routes/api.php` — не меняется (флаг уже глобальный, см. 5.4);
- `app/Http/Controllers/Api/V1/PostController.php` — `index`, `show`, `destroy`;
- `app/Http/Requests/SearchPostsRequest.php` — правила `rating`/`sort`/`period`;
- `app/Http/Requests/DeletePostRequest.php` — переиспользуется как есть (проверить `authorize()` для API-пользователя);
- тесты: новый `tests/Feature/Api/ApiPostParityTest.php` (теги И и `-тег`, мусорный `rating` → 422, автор видит свой `private`/`unlisted`, чужой/гость → 404, `destroy` с `reparent`/пулами и без тела), новый `tests/Feature/Api/ApiPublicReadTest.php` (при `false` — 401 на все read, с токеном — 200; при `true` — 200);
- доки: `docs/api-v1.md` (семантика `tags`, `period`, тело `DELETE`, чтение под флагом), `docs/review-2026-12-12-backend.md` (статус шага 5), `docs/PROGRESS.md`.

## 4. Гейты

Pest полный, PHPStan L7, Pint, переводы, `vp check`/Prettier (фронт не меняется).
Живая проверка на стенде: `GET /api/v1/posts?tags=a -b` совпадает с вебом; автор видит свой `private` через API; `DELETE` с `new_parent_ulid` переводит детей; временно `API_PUBLIC_READ=false` — гость получает 401 на чтение, с токеном — 200 (после проверки флаг вернуть).

## 5. Решения владельца (2026-12-13)

1. **Скрытый пост в API — 403**, как в вебе (не 404).
2. **`DELETE /api/v1/posts/{ulid}` принимает тело** (`family_action`, `new_parent_ulid`,
   `pool_actions`), как веб; без тела — прежнее поведение.
3. **`API_PUBLIC_READ=false`**: любой валидный токен Sanctum, без отдельной ability.
