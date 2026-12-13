# План волны 33 — шаг 6 ревью бэкенда (B7 + G1–G8)

> Источник: `docs/review-2026-12-12-backend.md`, шаг 6.
> Шаг 5 закрыт (CI `49088541446`, стенд `d3599e6`). Здесь — остаток ревью.
> Работаем батчами: каждый батч = отдельный коммит + гейты.

## 6.1. B7 — гонки «проверить, потом записать»

| Место | Что не так | Правка |
|---|---|---|
| `UpdatePostTagsAction::executeQuietly` | состояние «до» (`$post->tags()->get()`) читается вне транзакции | читать «до» внутри `DB::transaction` под `Post::…lockForUpdate()`; иначе две параллельные правки дают ложную историю и теряют изменения |
| `ensureTagsExist()` | `firstOrCreate` при гонке падает на уникальном `tags.name` | `createOrFirst` + ретрай с суффиксом при коллизии `slug` |
| `Tag::generateUniqueSlug()` | `exists()` + `insert` — гонка на `slug` | ретрай создания в `ensureTagsExist` (вызывающий); функция остаётся чистой |
| `FavoriteController::store`, `Api/V1/PostController::favorite` | `firstOrCreate` при двойном запросе → 500 на `unique(user_id, post_id)` | `createOrFirst` |

Тесты: повторное избранное идемпотентно; `ensureTagsExist` при существующем имени возвращает тот же тег;
история тегов соответствует реальным состояниям; два последовательных `execute` подряд не пишут ложный дифф.

## 6.2. G4 + G5 — очередь и длинные джобы

- **G4:** отдельное Redis-соединение `video` с `retry_after = 1860`; у `database`/`redis`
  (default/images/analytics/notifications) — короткий `retry_after` (90 с), иначе упавший
  воркер ждёт повтор 31 минуту. `ProcessUploadedVideoJob` → `onConnection('video')`,
  Horizon supervisor-video — `connection => 'video'`.
- **G5:** `ApplyTagAliasJob`, `RewriteTagArraysJob`, `MassEditTagsJob` — `#[Timeout]`, `#[Tries]`,
  `ShouldBeUnique` (уникальность по тегу/набору), чтобы таймаут супервизора не оставлял
  частичный результат и не запускались две одинаковые джобы.

Тесты: конфиг соединений (`retry_after`), атрибуты джоб, `uniqueId`/`ShouldBeUnique`,
видео-джоба уходит в соединение `video`.

## 6.3. G1 + G7 — N+1 и тип файла

- **G1:** `PREVENT_LAZY_LOADING=true` в `phpunit.xml` (+ комментарий, почему раньше был `false`),
  починить найденные N+1 (`PostDetailResource`, API `show`, страница поста).
- **G7:** `StorePostRequest` выбирает правила по типу, определённому **по содержимому**
  (`MediaType`/`finfo`), а не по расширению от клиента; тот же признак, что в `CreatePostAction`.

## 6.4. G2 + G3 — переводы и аналитика

- **G2:** переводы уже кэшируются на сервере (`Cache::rememberForever` + версия по mtime), но
  уходят в каждом Inertia-визите. Inertia 3 умеет `Inertia::once()` (проверено:
  `ResponseFactory::once`), поэтому `translations` отдаём once-пропом; клиент получает их один раз.
- **G3:** `TrackPageView` сейчас диспатчит `RecordAnalyticsEventJob` на каждый просмотр (плюс
  запрос поста). Буфер в Redis (список) + `FlushAnalyticsBufferJob` по расписанию (раз в минуту)
  пакетной вставкой; при недоступности Redis — fallback на прямой dispatch.

## 6.5. G6 — разгрузка `PostController` + ADR

`PostController` — 405 строк: загрузка, cookie-фильтры, сайдбар, related, страница поста.
Вынести в сервисы/контроллеры по границам; ADR о том, что кладём в `Actions`, `Services`,
`Support`, `Repositories`. Отдельный батч — риск сломать props-контракт.

## 6.6. G8 — кодировки

В `app/Actions/Posts/DeletePostAction.php` и `tests/e2e/support/actions.ts` комментарии —
UTF-8, прочитанный как CP1251 (мохито). Переписать; добавить тест-страж `EncodingTest`,
который ищет такие строки в `app/` и `tests/e2e/` (CI прогонит вместе с Pest).

---

## Порядок

1. 6.6 (быстро, снимает шум) → 6.1 → 6.2 — сегодня.
2. 6.3 → 6.4 — следующий заход.
3. 6.5 — отдельная волна (крупный рефакторинг, нужен просмотр владельца).

## Статус (2026-12-13)

- [x] 6.6 — кодировки + `EncodingTest` (`5be35bb`).
- [x] 6.1 — гонки B7: блокировка поста, `createOrFirst`, избранное (`cd7923b`).
- [x] 6.2 — соединения `long`/`images`/`analytics`, лимиты и уникальность джоб (`42f2725`).
- [x] 6.3 — N+1-гард в тестах + тип файла по содержимому.
- [x] 6.4 — переводы `Inertia::once` + Redis-буфер аналитики с пачечным flush.
- [x] 6.5 — разгрузка `PostController` + ADR-0027 (`50d8bec`, волна 36).

## Гейты для каждого батча

Pest (полный), PHPStan L7, Pint, `vp check`/Prettier при правках фронта; на стенд — после
зелёного CI (шаг 5 уже выложен).
