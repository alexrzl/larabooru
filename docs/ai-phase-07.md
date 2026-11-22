# AI-фаза 7 — Inertia-страницы (CRUD)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 7». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 7. Inertia-страницы (CRUD)

> Без сложной логики. Real-time, drag&drop, интерактив — в `TZ_DEVELOPER.md`.
> Все страницы — `resources/js/pages/{Module}/{Page}.svelte` с `lang="ts"`.
>
> **Статус 2026-11-22: 22 из 22 пунктов — ФАЗА 7 ЗАКРЫТА.** Батчи: A «Посты» (7.3), B «Теги и художники» (7.4, 7.5), C «Сообщество» (7.6–7.9), D1 «Профиль» (7.2), D2 «DMail» (7.10), D3/D4 «Админка» (7.11), E «Аутентификация и локализация» (7.1). Сделано вертикальным срезом (решение дня): страница + тонкий контроллер + маршрут + `interface Props` + `assertInertia`-тест. Маршруты и контроллеры — это чек-лист AI-Фазы 8, поэтому её пункты по готовым модулям закрываются здесь же.
>
> **Сверх чек-листа в батчах A–C:** `app/Support/Inertia/PaginationProps.php` (форма `{data, meta, links[]}` строго по контракту — Laravel отдаёт её иначе), `ui/PaginationLinks.svelte` (страничная пагинация для Inertia; курсорная `ui/Pagination` осталась для API/ADR-0009), заготовки Actions (посты/теги/заметки/комментарии/художники) + псевдокод, `PostTagHistoryResource`, `creator_name` в `ForumTopic`/`ForumPost`/`Pool` ресурсах, `Post::tagHistories()`, real-time-подписки `post.{ulid}` и `forum.topic.{ulid}`, `TagInput` в `Create.svelte`, `NoteEditor`.
>
> **Открытые вопросы батчей A–C:** (1) ADR-0020 требует 404 для `private`-постов посторонним, а `PostPolicy::view()` даёт 403 — нужен `Response::denyAsNotFound()` в политике (зона разработчика); (2) после загрузки поста редирект идёт на `home` (как в тестах Фазы 3), хотя страница поста уже есть — смена редиректа = правка 6 медиа-тестов, отдельное решение; (3) остались подписки `moderation.queue` и `user.{id}.jobs` (обе — в админке, батч D); (4) удаление поста из пула, редактирование `alias_id`/`group_id` у художника и слияние художников — не сделаны (UI/Фаза 6).

### 7.1. Аутентификация (уже есть в starter kit — адаптировать) ✅ (2026-11-22)
- [x] `pages/auth/Login.svelte`, `Register.svelte`, `ForgotPassword.svelte`, `ResetPassword.svelte`, `VerifyEmail.svelte` — переведены на ключи `auth.*` (файл `lang/{ru,en}/auth.php`), заголовки страниц экспортируются как ключи и переводятся в `AuthLayout`; заодно локализованы `ConfirmPassword`, `TwoFactorChallenge`, `settings/{Profile,Security,Appearance}`, `DeleteUser` и хлебные крошки (`Breadcrumbs` переводит `item.title`)
- Ловушка: наш `lang/{locale}/auth.php` **полностью заменяет** стандартный файл Laravel — штатные `failed`/`password`/`throttle` пришлось вернуть в него (иначе падает `LocalizationTest`)

### 7.2. Профиль ✅ (2026-11-21)
- [x] `pages/profile/Show.svelte`, `Edit.svelte`, `Blacklist.svelte`, `Subscriptions.svelte` — карточка со статистикой, правка био **и загрузка аватара**, чёрный список тегов (`text[]`), подписки на поиски; маршруты названы `account.*` (имена `profile.*` заняты starter kit), URL — `/profile…`
  - Аватар: файл кладётся в медиа-диск как есть (`avatars/{md5}.{ext}`), старый удаляется, отдаётся через `GET /media/...`; **ресайз/конвертация — Фаза 6 (медиа)**, см. `docs/dev-phase-06.md`
  - **Handle** (ADR-0023, 2026-11-21): публичный идентификатор `users.handle` (`[a-z0-9_.-]{3,32}`, unique), показывается на странице профиля и правится там же; при регистрации генерируется из e-mail, если не задан

### 7.3. Посты ✅ (2026-11-19, кроме Create из 3.4 — уже была)
- [x] `pages/posts/Index.svelte` (сетка + фильтры + пагинация) — `PostGrid`, `TagInput` в GET-фильтрах, `PaginationLinks`, связанные теги
- [x] `pages/posts/Show.svelte` (пост + теги + комментарии + заметки + видео) — медиа (`<video>` с постером / `<img>`), `NoteOverlay`, `CommentList` + `CommentForm`, голос/избранное/жалоба (заготовки Actions), real-time по каналу `post.{ulid}`
- [x] `pages/posts/Create.svelte` (базовая форма без drag&drop) — была с Фазы 3; теги переведены на `TagInput` (автодополнение)
- [x] `pages/posts/Edit.svelte` — форма (теги/источник/рейтинг/видимость) + удаление, `PATCH /posts/{ulid}`
- [x] `pages/posts/Favorites.svelte` — своё избранное, пагинация, пустое состояние

### 7.4. Теги ✅ (2026-11-19)
- [x] `pages/tags/Index.svelte`, `Show.svelte`, `Edit.svelte`, `Aliases.svelte`, `Implications.svelte` — `Tags/Index` строго по контракту (поиск/категория/сортировка), страница тега с постами/алиасами/импликациями, правка (переименование), модерация алиасов и импликаций
- Заготовки Actions: `Tags/RenameTagAction`, `Tags/ApproveTagAliasAction`, `Tags/ApproveTagImplicationAction` + псевдокод `docs/pseudocode/Tags/*` (переименование с правкой `posts.tags_array`, слияние с защитой от циклов, импликации чанками)

### 7.5. Художники ✅ (2026-11-19)
- [x] `pages/artists/Index.svelte`, `Show.svelte`, `Edit.svelte` — список с поиском, карточка со ссылками и постами по одноимённому тегу, правка имени/ссылок
- Заготовка Action: `Artists/UpdateArtistAction`; слияние художников (`MergeArtistsAction` + псевдокод) — Фаза 8/6

### 7.6. Комментарии ✅ (2026-11-19)
- [x] `pages/comments/Index.svelte` (модерация) — список с автором/постом/статусом, переключение «спам», удаление
- [x] `comments/CommentList.svelte`, `comments/CommentForm.svelte` — созданы в батче A (нужны странице поста)

### 7.7. Форум ✅ (2026-11-19)
- [x] `pages/forum/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte` — список тем, тема с ответами и real-time `forum.topic.{ulid}`, создание (заголовок + первое сообщение), правка (заголовок; sticky/lock — только модерация)
- Контроллеры `ForumTopicController`/`ForumPostController` + `UpdateForumTopicRequest` (создан здесь: `StoreForumTopicRequest` требует `body`)

### 7.8. Пулы ✅ (2026-11-19)
- [x] `pages/pools/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte` — `Pools/Show` строго по контракту; добавление поста по ULID (`PoolPostController`), удаление пула
- Видимость: публичные + свои, стафф видит все; удаление поста из пула (UI) осталось на потом

### 7.9. Заметки ✅ (2026-11-19)
- [x] `pages/notes/Index.svelte` (модерация), `notes/NoteEditor.svelte` (базовая форма координат + текст, встроена в `posts/Show.svelte`)

### 7.10. DMail ✅ (2026-11-21)
- [x] `pages/dmails/Index.svelte`, `Show.svelte`, `Create.svelte` — переписка с числом непрочитанных, тред (только участникам, 403 остальным), ответ в тред, новое сообщение (inline-insert по решению человека; broadcast `DmailReceived` — Фаза 6). Получатель выбирается из списка с фильтром: `components/users/UserPicker.svelte` + `GET /users/search` (поиск префиксом по `handle` и подстрокой по ФИО, без себя и отключивших приём писем; флаг `self_matched` объясняет пустую выдачу)
  - Уведомления: тост «Сообщение отправлено» (`common.dmail_sent`), отказ при отправке себе/отключившему приём, открытие треда помечает письма прочитанными; `unreadTotal` синхронизирует счётчик (бейдж в навигации — батч D)

### 7.11. Админка
- [x] `pages/admin/users/Index.svelte`, `Show.svelte` — поиск (имя/handle/e-mail), роли, статус бана, смена роли, история банов
- [x] `pages/admin/bans/Index.svelte`, `Create.svelte` — список и выдача бана (получатель через `UserPicker`), разбан
- [x] `pages/admin/ip-bans/Index.svelte`, `Create.svelte` — список и выдача бана по IP (unique `ip_addr`), разбан
- [x] `pages/admin/flagged/Index.svelte` (без real-time) — список нерешённых жалоб со статистикой, разрешение; real-time подписка на `moderation.queue` уже включена (продюсер `PostFlagged` — Фаза 6)
- [x] `pages/admin/jobs/Index.svelte` — список задач очереди с фильтром по статусу и real-time `admin.dashboard` (`JobFailed`)
- [x] `pages/admin/analytics/Dashboard.svelte` (заглушка) — счётчики домена + последние агрегаты
- [x] `pages/admin/settings/Index.svelte` — личные настройки (`user_settings`) + платформенная информация

**Приёмка фазы 7:**
- все страницы открываются;
- формы отправляются через Inertia;
- ошибки валидации и flash-сообщения отображаются;
- **для страниц из `docs/props-contract.md` — props в контроллере и `interface Props` в Svelte совпадают с контрактом;**
- **для остальных страниц — `interface Props` присутствует и заполнен по образцу Resources.**

---
