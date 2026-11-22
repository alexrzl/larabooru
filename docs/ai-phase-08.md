# AI-фаза 8 — Базовые контроллеры и маршруты

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 8». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 8. Базовые контроллеры и маршруты

> Сложные операции (upload, vote, moderation с broadcast) — у разработчика. Здесь — «скелет»: контроллер + маршрут + Inertia::render / Resource, без продвинутой логики.
> **Использовать PHP-атрибуты Laravel 13:** `#[Middleware(...)]`, `#[Authorize(...)]` на методах контроллеров вместо `$this->middleware()`.
> **Тонкие контроллеры** (0.4): вся бизнес-логика — в заготовках `Actions`/`Services` с `TODO`.

> **Статус 2026-11-22: контроллеры и заготовки сделаны вертикальными срезами Фазы 7; заготовки Actions/Services — в этом батче.** Отмеченное `[x]` реализовано и покрыто тестами. Внизу — «Остаток Фазы 8» с тем, что осознанно не делалось (и почему).

- [x] `AuthController` (login, register, logout, forgot, reset) — **N/A: реализовано через Laravel Fortify** (starter kit): маршруты пакета + `Actions/Fortify/{CreateNewUser, ResetUserPassword}`, страницы `pages/auth/*`
- [x] `ProfileController` (show, edit, update, blacklist CRUD, subscriptions CRUD) — `show/edit/update`, `blacklist` + `updateBlacklist`, `subscriptions` + `storeSubscription/destroySubscription`; update подписки в UI не нужен
- [x] `PostController` (index, show, create, store — заготовка, edit, update, destroy) — + `vote`/`flag`; `store` пока с инлайн-логикой (переедет в `CreatePostAction`)
- [x] `FavoriteController` (index, store, destroy)
- [x] `TagController` (index, show) — + `edit`/`update`
- [x] `TagAliasController` (index, store, approve, reject) — «reject» = `destroy` (удаление предложения)
- [x] `TagImplicationController` (index, store, approve, reject) — «reject» = `destroy`
- [x] `ArtistController` (index, show, create, store, edit, update, destroy) — + страница `artists/Create.svelte` (сверх чек-листа 7.5); нормализация ссылок — `UrlNormalizerService` (Фаза 6)
- [x] `CommentController` (index, store, destroy) — + `moderate` (спам)
- [x] `ForumTopicController` (index, show, store, edit, update, destroy, lock, sticky) — lock/sticky — через `update` с правом `forum.moderate`; `destroy` удаляет тему с ответами
- [x] `ForumPostController` (store, destroy) — удаление ответа с декрементом `response_count`
- [x] `PoolController` (index, show, create, store, edit, update, destroy, addPost, removePost, reorder) — reorder-эндпоинт (`PoolPostController::reorder`, `ReorderPoolPostsRequest`); drag&drop-интерфейс — разработчик
- [x] `NoteController` (store, update, destroy, versions) — `versions` отдаёт историю JSON (`NoteVersionResource`)
- [x] `DmailController` (index, show, store)
- [x] `FlaggedPostController` (index, resolve) — `AdminFlaggedController` (переименован под админку)
- [x] `Admin\UserController` (index, show, updateRole, ban, unban) — ban/unban через `BanController` (ресурс банов)
- [x] `Admin\BanController` (index, create, store, destroy)
- [x] `Admin\IpBanController` (index, create, store, destroy)
- [x] `Admin\JobTaskController` (index, show, retry, cancel) — index и show (страница `admin/jobs/Show`); retry/cancel — работа с очередью (разработчик, Фаза 6)
- [x] `Admin\AnalyticsController` (dashboard — заглушка)
- [x] `Admin\SettingController` (index, update)

**Заготовки Actions/Services** (с `// TODO` + `@see docs/pseudocode/...`):
- [x] `app/Actions/Posts/VotePostAction.php`, `CreatePostAction.php`, `UpdatePostTagsAction.php`
- [x] `app/Actions/Tags/ApproveTagAliasAction.php`, `ApproveTagImplicationAction.php`, `MassEditTagsAction.php`
- [x] `app/Actions/Moderation/FlagPostAction.php`, `ResolveFlagAction.php`, `BanUserAction.php`, `BanIpAction.php`
- [x] `app/Actions/Notes/SaveNoteAction.php`
- [x] `app/Actions/Artists/MergeArtistsAction.php` (+ `UpdateArtistAction` из Фазы 7)
- [x] `app/Services/ImageProcessing/ImageService.php` (в терминах `intervention/image`) — **уже был реализован на Фазе 3**
- [x] `app/Services/ImageProcessing/VideoService.php` (в терминах `pbmedia/laravel-ffmpeg`) — **уже был реализован на Фазе 3**
- [x] `app/Services/Search/PostSearchService.php` — уже был (Фаза 4)
- [x] `app/Services/Tags/TagResolverService.php` (новый), `RelatedTagsService.php` (уже был)
- [x] `app/Services/Notes/GeometryService.php` (новый)
- [x] `app/Services/Artists/UrlNormalizerService.php` (новый)

**Маршруты:**
- [x] `routes/web.php` — Inertia с `auth`/`verified` и правами (`#[Authorize]`, `can(...)` в контроллерах)
- [x] `routes/api.php` — `/api/v1/*`: публичное чтение по настройке `api.public_read` (ADR: без `auth:sanctum`, поиск/автодополнение доступны гостю). Запись (голос/жалоба/комментарий) — Фаза 7 разработчика
- [x] `routes/channels.php` — не пустая заготовка, а 7 каналов с авторизацией (Фаза 5, ADR-0021)

## Остаток Фазы 8

| Что | Почему не сделано |
|---|---|
| `Admin\JobTaskController::retry/cancel` | работа с очередью (разработчик, Фаза 6) |
| Drag&drop-интерфейс порядка в пуле | интерактив — `TZ_DEVELOPER.md`; серверный эндпоинт `pools.posts.reorder` готов |
| API-эндпоинты записи (`/api/v1/*`) | голос/жалоба/комментарий — Actions Фазы 6 + rate limiting (разработчик) |
| `UrlNormalizerService` в `ArtistController::store` | нормализация ссылок — сервис-заготовка (Фаза 6), пока `normalized_url = null` |

**Псевдокод (0.5):** `Tags/{TagResolverService, UpdatePostTagsAction, MassEditTagsAction}.md`, `Notes/GeometryService.md`, `Moderation/{ResolveFlagAction, BanUserAction, BanIpAction}.md`, `Artists/MergeArtistsAction.md`, `Posts/VotePostAction.md`, `Tags/{ApproveTagAliasAction, ApproveTagImplicationAction, RenameTagAction}.md`, `Tag/search.md`.

**Приёмка фазы 8:**
- все маршруты отвечают 200/302;
- API возвращает Resource (JSON:API);
- контроллеры передают ровно те props, что требует `interface Props` соответствующей страницы;
- все нетривиальные операции делегированы в `app/Actions/` или `app/Services/` (заготовки созданы AI, тела — `TODO` для разработчика);
- **для задач из списка 0.5 создан псевдокод в `docs/pseudocode/{Module}/{ActionName}.md`**;
- методы контроллеров ≤ 15 строк;
- контроллеры не содержат `DB::transaction`, `broadcast`, `Cache::forget`, работы с файлами, `if/else` бизнес-правил;
- feature-тесты зелёные.

---