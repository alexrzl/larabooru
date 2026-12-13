# Ревью бэкенда larabooru — выжимка и план исправлений

> **Источник:** `Ревью бэкенда larabooru — 2026-12-12.pdf` (автор Tim, ревью волны 30, коммит `84c85c4`).
> **Объём:** `larabooru.develop/app`, ~24 тыс. строк PHP. Метод: чтение кода, без прогона тестов/стенда.
> Не повторяет пункты ревью 2026-11-23 (безопасность) и 2026-11-28 (вёрстка/код).

---

## Выжимка

Каркас признан хорошим: тонкие контроллеры (где успели вынести), Actions и Policies,
курсорная пагинация с tie-breaker, `statement_timeout` только на поиске, блокировки при
удалении, подробные комментарии «почему так». Основные риски сконцентрированы в трёх местах:

1. **Загрузка поста не переживает сбой.** Логика загрузки существует в двух версиях (веб и API),
   которые уже разошлись. Джоба обработки не идемпотентна: после неудачи пост навсегда остаётся
   `pending` и занимает MD5, а повторно загрузить тот же файл нельзя.
2. **Счётчики тегов пересчитываются полным `COUNT(*)` из наблюдателя на каждое сохранение поста.**
   Массовые операции (алиас, переименование, mass edit) растут как «посты × теги × размер тега»
   и держат блокировки на популярных тегах.
3. **У тегов два источника истины** (`post_tag` и `posts.tags_array`), между ними асинхронные джобы
   без сверки. Поиск не разворачивает алиасы, а API-поиск работает по другой семантике, чем веб.

Итог по группам: **3 критических** (загрузка, идемпотентность джоб, счётчики), **7 средних**
(согласованность данных и архитектура), **8 мелких** (гигиена и производительность).

---

## Красное — критическое (исправить в первую очередь)

### A1. Две реализации загрузки, API-версия отстаёт
`app/Http/Controllers/PostController.php::store()` и `app/Actions/Posts/CreatePostAction.php`
делают одно и то же по-разному. Комментарий в Action обещает «переезд веба в Фазе 6/8», но этого
не произошло. Через API (`Api/V1/PostController::store → CreatePostAction`):
- проверка дубля идёт **без `withTrashed()`** → повторная загрузка файла мягко удалённого поста даёт 500 на уникальном индексе `posts.md5`;
- **нет перехвата `UniqueConstraintViolationException`** → два параллельных одинаковых аплоада дают 500;
- нет схемы «`unlisted` на время обработки, потом вернуть `public`»;
- видео определяется по `config('media.allowed.video_extensions')`, а в вебе — по `MediaSettings::videoFormats()` (настройка админки). При расхождении API отправит видео в image-джобу.

**Исправление:** оставить одну реализацию в `CreatePostAction` (эталон — веб-версия) и вызывать её из
обоих контроллеров. Добавить общий тест на дубль удалённого поста и на гонку для обоих входов.

### A2. `ProcessUploadedPostJob` / `ProcessUploadedVideoJob` не идемпотентны — сбой оставляет «мёртвый» пост
`app/Jobs/ProcessUploadedPostJob.php`:
- `addMedia($absolutePath)` перемещает временный файл. Исключение после этого (конверсии, `writeOriginalJpg`, `extractFrames`, запись кадров) → повторы из `#[Tries(3)]` падают на отсутствующем `tempPath`. Ретраи фактически бесполезны.
- `failed()` только сообщает об ошибке. Пост остаётся `pending` + `unlisted`, MD5 занят навсегда: повторно загрузить тот же файл нельзя («дубликат»), убрать пост может только стафф.
- Пост создаётся до сохранения временного файла и **вне транзакции**; при падении `storeAs()` остаётся осиротевший pending-пост.
- Джоба перезаписывает `posts.md5` значением из `ImageService` (`md5_file` того же файла) — сейчас безвредно, но при изменении файла в обработке появится второй путь к нарушению уникальности.

**Исправление:** копировать файл в Media Library (`preservingOriginal()`) и удалять `tmp/` только в конце;
либо в начале `handle()` проверять, что медиа уже есть, и продолжать с него. В `failed()` переводить пост
в явный статус (например, `failed`) и освобождать MD5 (soft delete + исключение из проверки дублей либо
обнуление `md5`), чистить `tmp/`. Создание поста и сохранение файла — так, чтобы ошибка второго шага
откатывала первый.

### A3. Счётчики тегов: полный пересчёт на каждое сохранение поста
`app/Observers/PostObserver.php::updated()` вызывает `CountersService::recomputeTags()` на любое
изменение поста (md5, width, frames_count, status, downloads_count). Это коррелированный `COUNT(*)`
по `post_tag JOIN posts` для каждого тега поста. Умножается:
- одна загрузка изображения сохраняет пост 3–4 раза (метаданные, `PostTagArrays::sync`, `frames_count`, статус) — каждый раз пересчёт всех тегов;
- `UpdatePostTagsAction` пересчитывает теги ещё раз сам (см. B1);
- `ApplyTagAliasJob`, `RewriteTagArraysJob`, `MassEditTagsAction` на каждом посте запускают пересчёт всех тегов (алиас на 50 тыс. постов × ~25 тегов ≈ 1,25 млн тяжёлых `UPDATE tags`);
- `UPDATE tags ... WHERE id IN (...)` берёт строчные блокировки на популярных тегах в несортированном порядке → ожидания и возможные дедлоки.

**Исправление:** пересчитывать только при реальной смене `tags_array`, `status`, `rating`, `deleted_at`
(`wasChanged([...])`). Для пользовательских правок перейти на дельты (`post_count ± 1` по разнице множеств,
ID отсортированы). Для массовых джоб отключать наблюдатель (`Post::withoutEvents` / `saveQuietly`) и делать
один пересчёт затронутых тегов в конце. Ночной `RecomputeAllCountersJob` оставить как страховку.

---

## Синее — средний уровень (архитектура и согласованность данных)

### B1. Двойные побочные эффекты в `UpdatePostTagsAction`
`PostTagArrays::sync()` сохраняет пост → `PostObserver::updated()` уже пересчитывает счётчики и отправляет
`PostTagsUpdated` внутри транзакции. Затем Action после транзакции снова пересчитывает счётчики и снова
отправляет `PostTagsUpdated`. Итог: два пересчёта и два события на одну правку, первое событие уходит до коммита.

**Исправление:** одна точка: либо наблюдатель (убрать вызовы из Action), либо Action с `saveQuietly()` в `PostTagArrays`.

### B2. События и джобы уходят до коммита транзакции
`config/queue.php` — на всех соединениях `after_commit => false`, ни одно событие не реализует
`ShouldDispatchAfterCommit`, при этом события/джобы рождаются внутри `DB::transaction` (наблюдатели в
`UpdatePostTagsAction`, `DeletePostAction`, `VotePostAction`). Последствия:
- `InvalidateRelatedTagsCache` (синхронный слушатель) сбрасывает кэш до коммита — параллельный читатель успевает заполнить его старыми данными;
- broadcast-события из очереди могут прочитать данные до коммита или уйти по откатанной транзакции (у `DeletePostAction` и API `destroy` стоит повтор ×3).

**Исправление:** включить `after_commit => true` для Redis-соединения (или `ShouldDispatchAfterCommit` на событиях и `afterCommit()` на джобах), инвалидацию кэша перенести в `DB::afterCommit()`.

### B3. Теги: два источника истины без сверки
Состав тегов хранится в `post_tag` (по нему счётчики) и денормализованно в `posts.tags_array`/`tags_string`
(по нему поиск). Синхронизация асинхронная:
- `RenameTagAction` меняет `tags.name` сразу, `tags_array` обновляет джоба. До завершения поиск по новому имени ничего не находит, по старому — находит. Упавшая джоба (тайм-аут на большом теге, без `Tries`) оставляет расхождение навсегда — сверки `tags_array ↔ post_tag` нет, ночная джоба чинит только счётчики;
- `RenameTagAction` проверяет занятость имени через `exists()`, потом `update()` — при гонке 500 на уникальном индексе вместо ошибки валидации.

**Исправление:** периодическая сверка (команда) `tags_array` против `post_tag` с починкой. Для переименования — синхронное обновление `tags_array` одним SQL (`array_replace(tags_array, old, new)` + пересортировка) в той же транзакции. Ловить `UniqueConstraintViolationException`.

### B4. Алиасы: поиск их не учитывает, применение неполное
- `PostSearchService::searchByTags()` нормализует имена, но **не вызывает** `TagResolverService::resolve()`. После одобрения алиаса `ApplyTagAliasJob` убирает исходный тег у постов → поиск по старому имени (`?tags=old_name`, ссылки, закладки) возвращает пустой список.
- `ApplyTagAliasJob` добавляет целевой тег, но не применяет его импликации и не пишет историю тегов → посты через алиас отличаются от отредактированных руками.
- `ApproveTagAliasAction`: смена `is_pending`, журнал модерации и диспатч вне транзакции, проверка `is_pending` не атомарна → двойное одобрение даёт две записи в журнале и две джобы.

**Исправление:** разворачивать алиасы в поиске (обязательные и исключённые теги), в джобе применять импликации через `TagResolverService`, одобрение — `UPDATE ... WHERE is_pending = true` в транзакции с проверкой числа затронутых строк.

### B5. API и веб — два разных приложения поверх одной модели
Правила видимости и поиска продублированы, копии разошлись:
- `GET /api/v1/posts?tags=a b` фильтрует через `tags_array && ...` → пересечение множеств = «a ИЛИ b». Веб и `POST /api/v1/posts/search` ищут «a И b» и поддерживают `-тег`. Комментарий называет это «пересечением», для пользователя это ИЛИ;
- `Api/V1/PostController::show()` захардкодил `active + public` вместо `PostPolicy::view()` — автор не видит через API свой `unlisted`/`private` пост, а веб показывает;
- `Api/V1/PostController::destroy()` повторяет часть `DeletePostAction` без пулов и выбора судьбы детей;
- параметр `rating` в `GET /api/v1/posts` уходит в запрос без проверки по списку значений.

**Исправление:** один слой запросов (`PostQuery` / `PostSearchService`) и одни Actions для веба и API. Видимость только через `scopeVisibleTo()` / Policy. Контроллеры API — адаптеры формата.

### B6. `API_PUBLIC_READ=false` закрывает только три эндпоинта
`config/api.php` обещает, что при `false` чтение доступно только с токеном, но в `routes/api.php` под флагом только `posts/search`, `tags/autocomplete`, `tags/resolve`. `GET posts`, `posts/{ulid}`, `tags`, `pools`, `artists`, `notes`, `comments`, `forum_topics` остаются публичными всегда.

**Исправление:** обернуть все read-маршруты в ту же группу, либо переименовать настройку и описать её реальную область.

### B7. Гонки «проверить, потом записать»
- `UpdatePostTagsAction`: состояние «до» читается вне транзакции и без блокировки поста → две одновременные правки дают неверную историю и могут потерять изменения одной стороны;
- `ensureTagsExist()`: `firstOrCreate` при гонке падает на уникальном `tags.name` → `createOrFirst`. `Tag::generateUniqueSlug()` — та же гонка на `slug`;
- API `favorite`: `firstOrCreate` при двойном запросе даёт нарушение `unique(user_id, post_id)` и 500.

**Исправление:** `lockForUpdate()` на посте внутри транзакции и чтение «до» там же; `createOrFirst`; общий перехват гонки для избранного.

---

## Зелёное — мелкие замечания (гигиена и производительность)

- **G1. N+1 не ловится тестами.** `preventLazyLoading` включается только при `APP_ENV=local` (`config/performance.php`), тесты идут с `testing`. Ленивые загрузки в `PostDetailResource` (автор, файлы, теги, отдельный `myVote`) и в API `show` не видны ни в CI, ни в проде. → включить `PREVENT_LAZY_LOADING=true` в `phpunit.xml`.
- **G2. Переводы в каждом ответе.** `HandleInertiaRequests::share()` отдаёт весь словарь локали (`translations`) при каждом Inertia-визите. → отдавать один раз (версионированный JSON / `Inertia::once`) и кэшировать на клиенте.
- **G3. Аналитика.** Одна джоба на каждый просмотр страницы + отдельный запрос поста в `TrackPageView` (контроллер уже загрузил). → писать в Redis-буфер и сбрасывать пачкой.
- **G4. `retry_after = 1860` на всех соединениях.** Нужно только для длинной видео-очереди; для `default`/`images` упавший воркер ждёт повтора 31 минуту. → вынести видео на отдельное соединение со своим `retry_after`.
- **G5. Длинные джобы без лимитов.** `ApplyTagAliasJob`, `RewriteTagArraysJob`, `MassEditTagsJob` без `timeout`/`tries` и не уникальны (`ShouldBeUnique`). → на большом теге убьёт таймаут супервизора, останется частичный результат.
- **G6. Толстый `PostController` (467 строк).** Загрузка, cookie-фильтры, сайдбар, связанные посты + service location через `app()` и неявные границы `Services`/`Support`/`Repositories`. → зафиксировать в ADR, что куда кладётся, и разгрузить контроллер.
- **G7. Валидация и обработка смотрят на разное.** `StorePostRequest` выбирает правила (image/video) по расширению от клиента, Action определяет тип по содержимому (`MediaType::extensionFor`). → выбирать правила по тому же признаку.
- **G8. Битая кодировка комментариев** в `app/Actions/Posts/DeletePostAction.php` (UTF-8, прочитанный как CP1251) и в `tests/e2e/support/actions.ts`. → добавить проверку в CI.

---

## План исправлений

Порядок — по критичности и зависимостям (совпадает с «Порядком работ» из ревью).

### Шаг 1 — A1 + A2: единая и идемпотентная загрузка
1. Свести обе версии к одной `CreatePostAction` (эталон — веб-версия); API-контроллер — адаптер.
2. `withTrashed()` в проверке дубля + перехват `UniqueConstraintViolationException`.
3. Схема «`unlisted` на время обработки → вернуть `public`» в обеих версиях.
4. Единый признак видео (по содержимому / `MediaSettings`), без расхождения конфигов.
5. Идемпотентная джоба: `preservingOriginal()` + удаление `tmp/` в конце (или проверка наличия медиа в начале `handle()`).
6. `failed()` → явный статус `failed`, освобождение MD5, очистка `tmp/`.
7. Транзакционная связка «создание поста + сохранение файла» с откатом.
8. Тесты: дубль удалённого поста и гонка для обоих входов (веб + API).

### Шаг 2 — A3 + B1: корректный пересчёт счётчиков
1. Пересчёт только при `wasChanged(['tags_array','status','rating','deleted_at'])`.
2. Дельты `post_count ± 1` для пользовательских правок (разница множеств, сортированные ID).
3. Массовые джобы — `saveQuietly`/`withoutEvents` + один пересчёт затронутых тегов в конце.
4. Убрать дублирующий пересчёт/событие из `UpdatePostTagsAction` (одна точка).

### Шаг 3 — B2: события и очередь после коммита
1. `after_commit => true` для Redis (или `ShouldDispatchAfterCommit`/`afterCommit()`).
2. Инвалидация кэша в `DB::afterCommit()`.

### Шаг 4 — B3 + B4: согласованность тегов и алиасов
1. Сверка `tags_array ↔ post_tag` (команда/периодически) с починкой.
2. Синхронное переименование `tags_array` одним SQL в транзакции + ловля `UniqueConstraintViolationException`.
3. Разворот алиасов в поиске (обязательные и исключённые теги).
4. `ApplyTagAliasJob`: импликации через `TagResolverService` + история тегов.
5. `ApproveTagAliasAction`: атомарный `UPDATE ... WHERE is_pending = true` с проверкой числа строк.

### Шаг 5 — B5 + B6: единый слой запросов/видимости + честный `API_PUBLIC_READ`
1. Общий `PostQuery`/`PostSearchService` и Actions для веба и API (поиск с единой семантикой `-тег`).
2. Видимость только через `scopeVisibleTo()`/`PostPolicy::view()`.
3. `destroy` API переиспользует `DeletePostAction`; валидация `rating` по списку.
4. `API_PUBLIC_READ` оборачивает все read-маршруты (или честно переименовать настройку).

### Шаг 6 — B7 и G1–G8: гонки, гигиена, производительность
1. `lockForUpdate()` + чтение «до» в транзакции; `createOrFirst` для тегов/слага; гонка избранного.
2. `PREVENT_LAZY_LOADING=true` в `phpunit.xml` + устранение найденных N+1.
3. Переводы — версионированный JSON один раз + кэш на клиенте.
4. Аналитика — Redis-буфер со сбросом пачкой.
5. Отдельное видео-соединение со своим `retry_after`; лимиты/`ShouldBeUnique` у длинных джоб.
6. Разгрузить `PostController`; ADR о границах `Services`/`Support`/`Repositories`.
7. Единый признак типа в валидации и обработке.
8. Починить кодировку комментариев + проверка кодировки в CI.

### Критерии приёмки
- Полный Pest зелёный (включая новые тесты на гонки двумя параллельными запросами и N+1 через `preventLazyLoading`).
- PHPStan L7 = 0, Pint, переводы, svelte-check/tsc/build.
- Живой стенд: повторная загрузка после сбоя, переименование/алиас тега без расхождения `tags_array`, API-поиск совпадает с вебом, `API_PUBLIC_READ=false` реально закрывает чтение.

---

## Статус шагов

### Шаг 1 (A1+A2) — сделано 2026-12-12
- **A1:** единая `CreatePostAction` (`execute(User, array $data, UploadedFile): Post`); веб и API только
  вызывают её. Дедуп с `withTrashed()` + `catch UniqueConstraintViolationException` (ошибка
  валидации вместо 500), схема `unlisted→public`, видео по `MediaSettings::videoFormats()`,
  токенизация тегов в Action (нормализация — в `TagResolverService`).
- **A2:** порядок «файл раньше поста» (сбой `storeAs` не оставляет пост; сбой диспатча откатывает
  и пост, и temp); `preservingOriginal()` в обеих джобах; temp удаляется в самом конце best-effort;
  ранний guard идемпотентности; `failed()` → `status = failed`, `md5 = null`, чистка медиа/файлов/temp.
- **Схема:** миграция `2026_12_12_000000_posts_failed_status_and_nullable_md5` (`md5` nullable,
  CHECK статуса + `failed`); `Post::STATUS_FAILED`; ADR-0026; TZ 4.2 обновлён.
- **Попутно:** `keepOriginalImages`/`keepOriginalVideos` действуют только при `publish = true`
  (regenerate не удаляет источник — риск Pro-ревью); `MediaPathGenerator` терпим к `md5 = null`.
- **Тесты:** `UploadIdempotencyTest` (temp переживает сбой после `addMedia` + успешный повтор;
  `failed()` освобождает MD5 и разрешает повторную загрузку; повторная доставка не плодит медиа),
  гонка unique для веба и API, API-партитет soft-deleted дубля и `unlisted→public`, откат при сбое
  `storeAs`, regenerate сохраняет оригинал при выключенной настройке.
- **Гейты:** Pest — полный прогон **1015 passed, 7 skipped (5312 assertions)**;
  PHPStan L7 — 0; Pint — чисто.
- **Стенд `3ad3351`** (12.12, 21:51 MSK): миграция `2026_12_12_000000` применена, smoke 8/8,
  `/health` = `3ad3351`. Живьём через API: PNG → 201, после обработки `GET` → 200
  (`status=active`, `visibility=public` — restore после `unlisted`); дубль файла soft-deleted
  поста → **422** `errors.file` (в старом API был бы 500). Тестовые данные убраны.

### Шаг 2 (A3+B1) — сделано 2026-12-12 (локально, стенд — следующим шагом)
- **A3 (гейт):** `PostObserver::updated()` пересчитывает счётчики только при
  `wasChanged(['tags_array','status','rating'])`; soft delete/restore идут через события
  `deleted`/`restored` (без двойного пересчёта). Сохранения ширины/размера/md5/кадров/
  скачиваний тяжёлый `COUNT(*)` больше не запускают.
- **A3 (массовые):** `ApplyTagAliasJob` — один `recomputeTags([source,target])` на пачку;
  `ApplyTagImplicationJob` — только консеквент, и только если был хоть один `attach`;
  `RewriteTagArraysJob` — счётчики не трогает (состав `post_tag` не меняется);
  `MassEditTagsAction` — `executeQuietly` по постам, множества затронутых тегов и **один**
  общий `recomputeTags` в конце. `CountersService::recomputeTags()` — ранний выход на `[]`,
  дедуп и сортировка ID (детерминированный порядок блокировок).
- **B1 (единая точка):** `PostTagArrays::sync()` → `saveQuietly()`; `PostTagsUpdated` и пересчёт
  на штатной правке шлёт только `UpdatePostTagsAction` (новый `executeQuietly()`; `execute()` =
  quiet + recompute + `invalidateCache` + событие; ранний выход при `before === after`).
  Observer по-прежнему шлёт событие только при прямой записи `tags_array` в обход Action
  (спека `RelatedTagsCacheTest`), поэтому двойного события нет.
- **Кэш:** тихие массовые пути явно сбрасывают `post:{id}`/`post:{id}:counters`
  (`PostRepository::invalidateCacheForMany` по чанкам); кэш связанных тегов обновляется одной
  инвалидацией на пачку (`ApplyTagAliasJob`/`ApplyTagImplicationJob`/`RewriteTagArraysJob`/
  `MassEditTagsAction`).
- **Отклонение от ревью (осознанное):** дельты `post_count ± 1` не вводились — Pro-дизайн
  показал, что основной выигрыш даёт гейт и батчинг, а дельты добавляют класс ошибок (дрейф от
  второго источника истины `tags_array` vs `post_tag`). Интерактивная правка пересчитывает
  ≤ ~30 тегов; ночной `RecomputeAllCountersJob` остаётся страховкой. Если профайлинг покажет
  горячий интерактивный путь — дельты добавим точечно в `UpdatePostTagsAction`.
- **Тесты:** `CountersTriggerTest` (гейт: width/downloads/frames не пересчитывают; rating
  пересчитывает; ровно одно `PostTagsUpdated` на правку и повтор тем же набором; пустой
  `recomputeTags`; alias и mass-edit — один `UPDATE tags` на пачку; rewrite не трогает
  счётчики; delete/restore — по одному пересчёту; alias сбрасывает `post:*`; счётчики после
  загрузки). Смежные: `CountersTest`, `TagPipelineTest`, `RelatedTagsCacheTest` — зелёные.
- **Pro-ревью диффа:** блокеров нет; закрыты medium (кэш поста в тихих путях, честный комментарий
  про соседей при rename) и low/nit (двойной пересчёт на restore, холостой пересчёт у implication,
  docblock’и, память в `MassEditTagsAction`).
- **Стенд `0e5bacb`** (12.12, 22:58 MSK): миграций нет, smoke 8/8, `/health` = `0e5bacb`.
  Живьём через API: PNG с тегом → 201, после обработки счётчики **1/1**; `rating→questionable` →
  **1/0**; незначимое `source` не пересчитало «испорченные» `999/999` (гейт работает);
  `rating→safe` → **1/1**; soft delete → **0/0**. Тестовые данные убраны.

### Шаг 3 (B2) — сделано 2026-12-12 (локально, стенд — следующим шагом)
- **Очередь:** `after_commit => true` в `config/queue.php` для `database`, `redis`, `beanstalkd`,
  `sqs`. Джобы и broadcast-события (`ShouldBroadcast` → `BroadcastEvent`) не уходят до коммита
  транзакции и не отправляются по откаченной; вне транзакции dispatch остаётся немедленным.
- **Инвалидация кэша после коммита:** новый `App\Support\Database\AfterCommit::run()` —
  внутри транзакции откладывает колбэк через `DB::afterCommit()`, вне её выполняет сразу.
  Используется в `PostObserver` (updated/deleted/forceDeleted/restored), в
  `UpdatePostTagsAction::execute` (действие может идти внутри внешней транзакции `UpdatePostAction`)
  и в `InvalidateRelatedTagsCache` (инвалидация related-кэша + `RecomputeRelatedTagsJob`).
- **Осознанное отклонение:** интерфейс `ShouldDispatchAfterCommit` на события не вешали —
  он откладывает и синхронных слушателей (аналитика, related-кэш), а в тестах
  `RefreshDatabase`-транзакция никогда не коммитится, поэтому эффекты перестали бы
  выполняться и тесты на поведение стали бы ложными. Вместо этого очередь откладывает
  сами джобы/broadcast (конфиг), а синхронные слушатели откладывают свои БД-эффекты через
  `AfterCommit`. Тестовое исключение в `AfterCommit` (`runningUnitTests`) — осознанное:
  продакшен-ветка (после коммита) проверяется предикатом, поведение тестов сохраняется.
- **Тесты:** `DeferredInvalidationTest` (конфиг `after_commit` для database/redis + фактический
  `dispatchAfterCommit` у соединений; helper выполняет сразу в тестах; `shouldDefer` истинно
  в транзакции вне тестов). Смежные `RelatedTagsCacheTest`/`CountersTest` — зелёные.
- **Pro-ревью:** OK с замечаниями, блокеров нет. Закрыты low: неточный docblock
  `PostTagsUpdated` (событие может прийти **внутри** внешней транзакции), явная транзакция
  в тесте вместо зависимости от `RefreshDatabase`, оговорка про дефолтное соединение в
  `AfterCommit`. Зафиксировано вне шага: двойной `PostStatusChanged` в
  `ResolveFlagAction`/`AutoFlagPostJob` (наблюдатель + явный dispatch) — предсуществующее,
  к B2 не относится, отдельный тикет.
- **Стенд `60c0614`** (13.12, 09:35 MSK): миграций нет, smoke 8/8, `/health` = `60c0614`.
  Живьём: `QUEUE_CONNECTION=redis`, `after_commit=true` у database/redis; job, отправленный
  внутри `DB::transaction`, до коммита в очереди отсутствовал (0), после коммита появился (1);
  тестовая очередь очищена.

### Шаг 4 (B3+B4) — сделано 2026-12-13 (локально, стенд — следующим шагом)
- **B3 (переименование):** `RenameTagAction` — одна транзакция: name/slug/category/flags и
  `posts.tags_array`/`tags_string` всех постов тега через новый
  `PostTagArrays::syncForTag()` (один `UPDATE … FROM` с `array_agg`/`string_agg` и тем же
  `ORDER BY`, что и `Tag::sortCanonical`); триггер `search_vector` пересобирается сам.
  `UniqueConstraintViolationException` → `ValidationException('name')` вместо 500. `RewriteTagArraysJob`
  оставлен как бэкстоп и для инвалидации `post:*`/related, но больше не единственный путь.
  `TagController::update` отдаёт category/флаги действию (история — одним диффом после).
- **B3 (сверка):** команда `tags:reconcile-arrays` (dry-run по умолчанию, `--fix`,
  `--chunk`, `--limit`) сравнивает `tags_array`/`tags_string` с каноническим набором из
  `post_tag` (LATERAL + `IS DISTINCT FROM`), чинит `syncForPosts` + сбрасывает `post:*`/related;
  exit 1 при найденном drift без `--fix`; расписание — ежедневно 04:15 с `--fix`.
- **B4 (поиск):** `PostSearchService` разворачивает одобренные алиасы для обязательных и
  исключённых тегов; pending-алиасы не разворачиваются, цикл алиасов деградирует к сырым
  именам с `Log::warning` (поиск не падает).
- **B4 (алиас-job):** `ApplyTagAliasJob` применяет целевой тег **и его транзитивные импликации**
  (`applyImplications` до цикла), пересчитывает счётчики по source+targets, инвалидирует
  related по всем затронутым; историю массово не пишет (как и другие массовые джобы).
- **B4 (одобрение):** `ApproveTagAliasAction` и `ApproveTagImplicationAction` — `DB::transaction`
  + атомарный `UPDATE … WHERE is_pending = true` с проверкой числа строк; журнал и dispatch
  внутри транзакции (очередь `after_commit` из Шага 3). Двойное одобрение — одна запись журнала,
  одна джоба, проигравший получает 422.
- **Схема:** частичный индекс `tag_aliases (name) WHERE is_pending = false` под `resolve()` в
  горячем поисковом пути (миграция `2026_12_13_000000`).
- **Тесты:** `AliasSearchTest` (алиас/исключение/pending/цикл + HTTP-эндпоинт поиска), `TagRenameSyncTest`
  (синхронный `tags_array`, пересортировка при смене категории, гонка имени), `ApproveTagAliasAtomicTest`
  (двойное одобрение, защита), `AliasJobImplicationsTest`, `ReconcileTagArraysTest`
  (dry-run/`--fix`/чистый повтор/`--limit`/расписание); в `TagPipelineTest` добавлен ассерт немедленного
  `tags_array` до запуска джобы.
- **Известное вне шага (follow-up):** `TagHistoryService::revert` и `TagManagementService::changeCategory`
  (bulk) меняют name/category без `syncForTag` — их выравнивает ночная сверка; цель алиаса,
  мягко удалённая, не отклоняется при одобрении; `RewriteTagArraysJob` после синхронного
  `syncForTag` делает повторный `UPDATE` (идемпотентный бэкстоп).

### Шаг 5 (B5+B6) — сделано 2026-12-13

- **B5 (единый поиск):** `Api/V1/PostController::index` разбирает теги тем же
  `PostSearchService` (`parseTagList` + `searchByTags`): пробел — «И», `-тег` исключает,
  алиасы разворачиваются. Раньше `tags_array &&` давал «ИЛИ» и API отвечал не как веб.
  Фильтры валидируются (`rating` ∈ `safe/questionable/explicit`, `sort` ∈ `id/score`,
  `period` ∈ `week/month`), мусор → 422; добавлен `period` (`byPeriod`); лента —
  `active()->listed()` вместо хардкода `status + visibility`.
- **B5 (видимость):** `show()` — `Gate::authorize('view', $post)`: автор видит свой
  `private`/`unlisted` и через API, гость — только `safe`, стафф — любой. Решение
  владельца 2026-12-13: существующий скрытый пост в API — **403** (как в вебе),
  несуществующий — 404.
- **B5 (удаление):** `destroy()` переиспользует `DeletePostRequest` + `DeletePostAction`:
  судьба детей (`keep`/`reparent`) и пулов задаётся телом, как в вебе; без тела дети
  отделяются, пулы остаются.
- **B6:** проверка показала, что `API_PUBLIC_READ=false` уже закрывает **всё** чтение
  с С8 (2026-11-23): `EnsureApiReadAccess` стоит в группе `api` (`bootstrap/app.php`),
  а под флагом в `routes/api.php` только три «поисковых» маршрута — отсюда ложное
  впечатление ревью. Кода не потребовалось; тест расширен на
  posts/tags/artists/forum/pools/openapi/comments/notes (401 без токена, 200 с токеном),
  `docs/api-v1.md` уточнён.
- **Тесты:** новый `ApiPostParityTest` (автор видит свой private; чужой и гость — 403;
  валидация фильтров; `rating`/`period`; DELETE с reparent и без тела), обновлены
  `PostsApiTest` (теги «И» и `-тег`, скрытый — 403), `ApiVisibilityTest` (флаг
  закрывает все read-маршруты), `GuestSafePostsTest` (403 вместо 404).
- **Гейты:** полный Pest — **1049 passed, 7 skipped (5424 assertions)**; единственный
  fail — предсуществующий тест на старый контракт (404), обновлён и перепроверен
  отдельно. PHPStan L7 — 0, Pint — чисто, `vp check` — чисто. **CI `49088541446`
  (eda156c) — полностью зелёный**: Pint, переводы, `vp check`, Prettier, контраст,
  PHPStan L7, Pest с покрытием; Playwright E2E и «Сборка образа».
  **Стенд:** не выложен.

### Шаг 6 — частично (6.1, 6.2, 6.6) — 2026-12-13

- **6.1 (B7, гонки):** `UpdatePostTagsAction::executeQuietly` читает состояние «до»
  внутри `DB::transaction` под `Post::…lockForUpdate()` — две параллельные правки не
  пишут ложную историю и не теряют изменения; после транзакции модель вызывающего
  обновляется. `ensureTagsExist` — `createOrFirst` вместо `firstOrCreate` + повтор
  с суффиксом при редкой гонке `slug`. `FavoriteController::store` и API
  `favorite` — `createOrFirst` (повторный клик не даёт 500). `TagHistoryService::revert`
  повторяет `update` при гонке `slug`.
- **6.2 (G4+G5, очередь):** короткие очереди — 150 с (`default`/`notifications`),
  `database` — 90 с; отдельные соединения `long` (1860 с) для `video`/`tags`,
  `images` (660 с) и `analytics` (360 с). Horizon: `supervisor-video` и новый
  `supervisor-tags` читают с `long`, `supervisor-images`/`supervisor-analytics` — со
  своих соединений. `ProcessUploadedPostJob`/`RegeneratePreviewsJob` →
  `images`, аналитические джобы → `analytics`, видео → `long`. `ApplyTagAliasJob`,
  `RewriteTagArraysJob`, `MassEditTagsJob` — `ShouldBeUnique`, `#[Timeout]`, `#[Tries]`
  и очередь `tags`. Явные соединения наследуют драйвер от `QUEUE_CONNECTION`:
  при `sync` (тесты, e2e) джобы выполняются сразу, в проде — Redis.
- **6.6 (G8, кодировки):** в `DeletePostAction` и `tests/e2e/support/actions.ts`
  восстановлены комментарии (UTF-8, прочитанный как CP1251), добавлен тест-страж
  `EncodingTest` — ищет такие строки в `app/`, `tests/e2e/`, `resources/js`.
- **Тесты:** `FavoriteIdempotencyTest` (2), `TagPipelineTest` +2 (дубли имён, история
  на устаревшей модели), `QueueTopologyTest` (6), обновлены `QueueRetryTest` и
  `QueueConfigTest` под per-connection `retry_after`, `EncodingTest`.
- **Гейты:** Media+Tags+Counters — **165 passed, 7 skipped**; Queue/Quality — 10;
  PHPStan L7 — 0; Pint — 696 файлов. **CI `49097671159` (c92e648) — зелёный**
  (Pest с покрытием, E2E, образ); E2E поймал баг раскладки соединений до выкладки.
- **Осталось:** 6.3 (G1 N+1 + G7 тип файла), 6.4 (G2 переводы once + G3 буфер
  аналитики), 6.5 (G6 разгрузка `PostController` + ADR).

### Шаг 6.3 (G1 + G7) — сделано 2026-12-13

- **G1 (N+1):** `PREVENT_LAZY_LOADING=true` в `phpunit.xml` (блоки `<env>` и
  `<server>`) — гард работает на всём прогоне, а не только в `LazyLoadingTest`.
  Флаг `preventAccessingMissingAttributes` отделён от него
  (`config/performance.php`, `PREVENT_ACCESSING_MISSING_ATTRIBUTES=false`): раньше
  именно из-за склейки гард держали выключенным (`$user->locale` и подобное).
  `LazyLoadingTest` больше не выключает гард насовсем, а восстанавливает значение
  из конфига. API `show()` грузит `user.profile` и `files` заранее. Добавлен
  `LazyLoadingGuardTest` (гард реально бросает `LazyLoadingViolationException`
  на выборке из нескольких моделей — Laravel 13 ставит per-model флаг в `hydrate()`
  только для коллекций).
- **G7 (тип файла):** `StorePostRequest`, `ImageFileRule`, `VideoFileRule`
  определяют расширение через `MediaType::extensionFor()` (по содержимому/MIME),
  а не по имени от клиента. PNG с именем `clip.mp4`/`clip.webm` проходит
  image-валидацию и сохраняется как `png` (тест в вебе и API).
- **Гейты:** полный Pest — см. PROGRESS; Pint/PHPStan — 0.

### Шаг 6.4 (G2 + G3) — сделано 2026-12-13

- **G2 (переводы):** `HandleInertiaRequests` отдаёт `translations` как
  `Inertia::once(fn () => ...)` (Inertia 3 `OnceProp`): словарь больше не
  пересылается на каждом Inertia-визите, клиент кэширует его сам. Серверный кэш
  (`Cache::rememberForever` + версия по mtime) не менялся. Тест: проп приходит
  как `OnceProp`; значения по-прежнему в `LocalizationTest`.
- **G3 (аналитика):** новый `AnalyticsBuffer` (интерфейс `AnalyticsBufferContract`
  + Redis-реализация): `track()` делает `RPUSH` одной командой на событие;
  `FlushAnalyticsBufferJob` (`ShouldBeUnique`, `#[Timeout(120)]`, соединение
  `analytics`) раз в минуту забирает до `analytics.buffer.chunk` (500) событий
  и вставляет пачкой, до 10 пачек за проход. Если Redis недоступен, `push()`
  возвращает `false`, и `AnalyticsService` откатывается на прежний
  `RecordAnalyticsEventJob` — события не теряются. В тестах буфер выключен
  (`ANALYTICS_BUFFER_ENABLED=false` в `phpunit.xml`), чтобы проверки оставались
  детерминированными; логика буфера проверяется с моком Redis.
- **Тесты:** `AnalyticsBufferTest` (push/drain/битые записи/недоступный Redis),
  `AnalyticsBufferFlushTest` (пачечная вставка, расписание, буфер vs fallback),
  тест once-пропа в `LocalizationTest`.
- **Гейты:** Analytics+Localization — 29 passed; EnvExample/SharedProps/Pages — 121;
  Pint — 702; PHPStan L7 — 0. Полный Pest и CI — по PROGRESS.

### Шаг 6.5 (G6) — сделано 2026-12-13

- **Контроллеры:** `PostController` — **405 → 175 строк**, только HTTP-адаптер;
  `HomeController` больше не вызывает метод контроллера, а использует общий сервис.
  `app()` в контроллерах постов не осталось.
- **Новые сервисы:** `PostListFilters` (cookie/URL-правила), `PostFeedService`
  (лента, сортировка, пагинация, related tags), `PostIndexPageService` (props
  `posts/Index` для `/posts` и главной), `RelatedPostsService`, `PostResolver`
  (гибридный адрес D-1), `PostPageService` (props `posts/Show`), `PostPermissions`
  (карта `can.*`).
- **ADR-0027 «Границы слоёв»:** Controllers — HTTP-адаптеры; Actions — одна
  операция записи; Services — чтение и доменная логика; Repositories — только
  кэш-чтение; Support — чистые хелперы; Requests — валидация; Resources —
  сериализация; Jobs — асинхронная идемпотентная операция. Зафиксировано
  направление зависимостей и правило выбора слоя для нового кода.
- **props не менялись** — `docs/props-contract.md` правок не требует;
  `assertInertia`-тесты страниц остаются стражем формы.
- **Тесты:** `PostListFiltersTest` (7: URL > cookie, пустой `rating` = сброс,
  мусор → null, гостю cookie не читается, массив-cookie игнорируется);
  `Posts` — 109 passed, `Pages` + фильтры — 137 passed. Pint — 710 файлов,
  PHPStan L7 — 0. Полный Pest и CI — по PROGRESS.

### Follow-up'ы шагов 3–4 закрыты (волна 37, 2026-12-13)

- **`TagHistoryService::revert` и `TagManagementService::changeCategory`** теперь
  синхронизируют `posts.tags_array`/`tags_string` сразу (`PostTagArrays::syncForTag`
  в транзакции) и ставят `RewriteTagArraysJob` для кэша — ночная сверка больше не
  единственный выравниватель. Тесты: откат переименования и bulk-категория
  (порядок пересобирается без `tags:reconcile-arrays`).
- **`ApproveTagAliasAction`**: мягко удалённая цель отклоняется (422
  `common.alias_target_missing`), алиас остаётся `pending`, журнал и
  `ApplyTagAliasJob` не создаются.
- **`PostStatusChanged`**: убраны явные `dispatch()` из `ResolveFlagAction` и
  `AutoFlagPostJob` — единственный источник наблюдатель `PostObserver`; тесты
  проверяют ровно одно событие.
