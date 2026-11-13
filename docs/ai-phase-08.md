# AI-фаза 8 — Базовые контроллеры и маршруты

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 8». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 8. Базовые контроллеры и маршруты

> Сложные операции (upload, vote, moderation с broadcast) — у разработчика. Здесь — «скелет»: контроллер + маршрут + Inertia::render / Resource, без продвинутой логики.
> **Использовать PHP-атрибуты Laravel 13:** `#[Middleware(...)]`, `#[Authorize(...)]` на методах контроллеров вместо `$this->middleware()`.
> **Тонкие контроллеры** (0.4): вся бизнес-логика — в заготовках `Actions`/`Services` с `TODO`.

- [ ] `AuthController` (login, register, logout, forgot, reset)
- [ ] `ProfileController` (show, edit, update, blacklist CRUD, subscriptions CRUD)
- [ ] `PostController` (index, show, create, store — заготовка, edit, update, destroy)
- [ ] `FavoriteController` (index, store, destroy)
- [ ] `TagController` (index, show)
- [ ] `TagAliasController` (index, store, approve, reject)
- [ ] `TagImplicationController` (index, store, approve, reject)
- [ ] `ArtistController` (index, show, create, store, edit, update, destroy)
- [ ] `CommentController` (index, store, destroy)
- [ ] `ForumTopicController` (index, show, store, edit, update, destroy, lock, sticky)
- [ ] `ForumPostController` (store, destroy)
- [ ] `PoolController` (index, show, create, store, edit, update, destroy, addPost, removePost, reorder)
- [ ] `NoteController` (store, update, destroy, versions)
- [ ] `DmailController` (index, show, store)
- [ ] `FlaggedPostController` (index, resolve)
- [ ] `Admin\UserController` (index, show, updateRole, ban, unban)
- [ ] `Admin\BanController` (index, create, store, destroy)
- [ ] `Admin\IpBanController` (index, create, store, destroy)
- [ ] `Admin\JobTaskController` (index, show, retry, cancel)
- [ ] `Admin\AnalyticsController` (dashboard — заглушка)
- [ ] `Admin\SettingController` (index, update)

**Заготовки Actions/Services** (с `// TODO` + `@see docs/pseudocode/...`):
- [ ] `app/Actions/Posts/VotePostAction.php`, `CreatePostAction.php`, `UpdatePostTagsAction.php`
- [ ] `app/Actions/Tags/ApproveTagAliasAction.php`, `ApproveTagImplicationAction.php`, `MassEditTagsAction.php`
- [ ] `app/Actions/Moderation/FlagPostAction.php`, `ResolveFlagAction.php`, `BanUserAction.php`, `BanIpAction.php`
- [ ] `app/Actions/Notes/SaveNoteAction.php`
- [ ] `app/Actions/Artists/MergeArtistsAction.php`
- [ ] `app/Services/ImageProcessing/ImageService.php` (в терминах `intervention/image`)
- [ ] `app/Services/ImageProcessing/VideoService.php` (в терминах `pbmedia/laravel-ffmpeg`)
- [ ] `app/Services/Search/PostSearchService.php`
- [ ] `app/Services/Tags/TagResolverService.php`, `RelatedTagsService.php`
- [ ] `app/Services/Notes/GeometryService.php`
- [ ] `app/Services/Artists/UrlNormalizerService.php`

**Маршруты:**
- [ ] `routes/web.php` — Inertia с `auth`/`role`
- [ ] `routes/api.php` — `/api/v1/*` с `auth:sanctum`
- [ ] `routes/channels.php` — пустая заготовка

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
