# Фаза 5 — Real-time (Reverb ^1.11)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 5). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус 2026-11-18: фаза закрыта — все пункты, кроме четырёх подписок на страницах в 5.4** (они ждут страниц из AI-Фазы 7; каналы, 13 событий и композаблы готовы). 5.2 (каналы) и часть 5.4 (клиентский слой) сделаны 2026-11-17, остальное (5.1 события, 5.3 реализация и троттлинг, 5.5 деплой) — 2026-11-18. Всё это зона разработчика (AGENTS.md п. 4, ADR-0003 п. 8), но выполнено AI **по явному поручению человека**: см. ADR-0021 п. 9. Коммит: `db5d133`.

### ФАЗА 5. Real-time (Reverb ^1.11) 🔗

#### 5.1. Broadcast-события (13 — эталон: раздел 6 ТЗ + ADR-0021) ✅ (2026-11-18)
> Классы в `larabooru.develop/app/Events/`: `implements ShouldBroadcast`, `broadcastOn()` по таблице каналов, `broadcastWith()` строго по таблице payload'ов, короткое имя события через трейт `Concerns/BroadcastsAsShortName` (иначе Laravel отправляет FQCN — поймано живой проверкой). Правило приватности — трейт `Concerns/BroadcastsOnPostChannel`: у `private`-постов `broadcastOn()` пуст (ADR-0021).
> **Продюсеры:** `PostObserver` → `PostStatusChanged`; `JobFailureReporter` → `JobFailed`; `PostVoteObserver` → `BroadcastPostScoreChangedJob` → `PostScoreChanged`. Остальные 9 событий ждут своих продюсеров: `CommentPosted`/`NoteUpdated`/`ForumReplyPosted`/`PostFlagged`/`CommentFlagged`/`DmailReceived`/`TagSubscriptionMatch`/`UserBanned` — Actions Фазы 6, `JobProgressUpdated` — прогресс задач (Фаза 6/10), `AnalyticsUpdated` — Фаза 8.

- [x] `CommentPosted`, `NoteUpdated`, `PostStatusChanged`, `PostScoreChanged` — канал `post.{postUlid}`
- [x] `ForumReplyPosted` — `forum.topic.{topicUlid}`
- [x] `PostFlagged`, `CommentFlagged` — `moderation.queue`
- [x] `DmailReceived`, `TagSubscriptionMatch`, `UserBanned` — `user.{userId}`
- [x] `JobProgressUpdated` — `user.{userId}.jobs`
- [x] `AnalyticsUpdated`, `JobFailed` — `admin.dashboard`
- [x] `presence.online` (`join` / `leave`) — presence-колбэки Echo, отдельных классов PHP не требуют

#### 5.2. Каналы (`routes/channels.php`) ✅ (2026-11-17)
> Регистрируются базовые имена без префиксов (требование Laravel). `presence.online` в разделе 6 — presence-канал с базовым именем `online` (протокольное имя `presence-online`, клиент — `Echo.join('online')`). Публичные каналы `post.{ulid}` и `forum.topic.{ulid}` callback'а не имеют: клиент подписывается на них без `/broadcasting/auth`, приватность обеспечивает ADR-0021. Авторизация подключена через `withBroadcasting()` в `bootstrap/app.php` (маршрут `GET|POST /broadcasting/auth`, middleware `web`).
> Тесты: `tests/Feature/Broadcast/ChannelAuthorizationTest.php` — 6 тестов (presence, владелец `user.{id}` и `user.{id}.jobs`, роли `moderation.queue`/`admin.dashboard`, отсутствие callback'ов у публичных каналов).

- [x] `presence.online` — все авторизованные (базовое имя `online`)
- [x] `user.{userId}` — только сам пользователь
- [x] `user.{userId}.jobs` — только сам пользователь
- [x] `post.{postUlid}` — публичный (без callback'а)
- [x] `forum.topic.{topicUlid}` — публичный (без callback'а)
- [x] `moderation.queue` — `role:moderator|admin`
- [x] `admin.dashboard` — `role:admin`

#### 5.3. Реализация ✅ (2026-11-18)
> Payload'ы `broadcastWith()` — строго по таблице раздела 6 ТЗ (ADR-0021); `broadcastAs()` возвращает basename класса (трейт `BroadcastsAsShortName`) — иначе Laravel отправляет событие под FQCN и клиент его не поймает. События публичных каналов отправляются только для постов с `visibility = public|unlisted` (ADR-0020/ADR-0021).

- [x] Broadcasting driver = `reverb` — в `.env.example` (было) и в локальном `.env` (2026-11-18); перед этим драйвер был `log`
- [x] События через `ShouldBroadcast` + `broadcastOn()` + `broadcastAs()` + `broadcastWith()` — 13 классов + трейты `BroadcastsAsShortName`/`BroadcastsOnPostChannel`
- [x] Троттлинг для `PostScoreChanged` (раз в 5 сек через delayed job) — `Jobs/BroadcastPostScoreChangedJob` (`ShouldBeUnique`, `uniqueFor = 5`, задержка 5 с, перечитывает актуальный `score`), вызывает `PostVoteObserver`

**Тесты 5.1/5.3:** `tests/Feature/Broadcast/BroadcastEventsTest.php` — 8 тестов: каналы и точный набор ключей payload'а для всех 13 событий, короткое имя `broadcastAs()`, отсутствие служебных полей на публичных каналах, пустой `broadcastOn()` для `private`-постов, диспатч из `PostObserver`/`JobFailureReporter`, троттлинг (один джоб на серию голосов + уникальный лок), актуальный `score` в payload.

#### 5.4. Svelte (частично — 2026-11-17)
> Готовы транспортные примитивы и общий layout; подписки на страницах (`posts/Show`, `forum/Show`, админка) появятся вместе со страницами — AI-Фаза 7.

- [x] `composables/useEcho.ts` — обёртка с автоотпиской, типы для событий (`subscribeEcho` + `useEcho`)
- [x] `composables/usePresence.ts` — счётчик онлайн
- [x] `stores/notifications.ts` — счётчик DMail + тосты
- [x] Подписка на `post.{ulid}` в `pages/posts/Show.svelte` — сделано 2026-11-19 (батч A→C): `subscribeEcho` + `router.reload`, слияние сообщений по ULID
- [x] Подписка на `forum.topic.{ulid}` в `pages/forum/Show.svelte` — сделано 2026-11-19: ответы добавляются в живой список, без перезагрузки
- [x] Подписка на `user.{id}.jobs` в админке и на странице загрузки — сделано 2026-11-22: страница загрузки слушает свои задачи и показывает тост прогресса (`common.job_progress_toast`); админка слушает `admin.dashboard` (`JobFailed`) — это отдельный канал по ТЗ 6
- [x] Подписка на `moderation.queue` в `pages/admin/flagged/Index.svelte` — сделано 2026-11-21 (батч D4): `PostFlagged` → `router.reload({only: ['flaggedPosts','stats']})`
- [x] Инициализация Echo в `app.ts`: `window.Echo = createEcho()` (без `VITE_REVERB_APP_KEY` — `null`, страницы работают)

**Дополнительно (сверх чек-листа):** типы payload'ов всех 13 событий — `resources/js/types/events.ts` (+ имена каналов); подписка на `user.{id}` в `layouts/AppLayout.svelte` (тост «новое сообщение»); ключ `common.dmail_received` в `lang/ru|en/common.php`; `laravel-echo ^2.6.3`, `pusher-js ^8.6.0` в `package.json`; `VITE_REVERB_*` добавлены в локальный `.env` (без них браузерный Echo не создаётся).

#### 5.5. Reverb deployment ✅ (2026-11-18)
- [x] Docker-сервис `reverb` — объявлен в `docker-compose.yml` ещё в Фазе 1 (порт 8080, `php artisan reverb:start`)
- [x] Nginx: WebSocket-proxy `/app/*` → Reverb — `docker/nginx/default.conf` (динамический резолвинг `reverb:8080`, `Upgrade`/`Connection`, `proxy_read_timeout 3600s`)
- [x] Redis pub/sub для горизонтального масштабирования Reverb — `REVERB_SCALING_ENABLED=true` + `REVERB_SCALING_CHANNEL=reverb` в сервисе `reverb` (compose) и в `.env.example` (local — `false`)
- [x] TLS (wss://) в prod — закомментированный prod-блок в `docker/nginx/default.conf` (443 + сертификаты) и запись в `.env.example` (`REVERB_SCHEME=https`); домен и сертификаты — инфраструктура разработчика

**Приёмка фазы 5:** открыты две вкладки с постом — комментарий в первой появляется во второй без перезагрузки; DMail приходит в real-time; очередь модерации обновляется у всех модераторов.

> **Живая проверка 2026-11-18 (Docker-стек):** Reverb поднят (`Starting server on 0.0.0.0:8080`), `/broadcasting/auth` гостю → 403, `GET /` → 200, прокси nginx `/app/{key}` отвечает так же, как прямой порт. Сквозной смоук: событие `PostStatusChanged` отправлено из приложения → очередь → `queue:work` → WebSocket-подписчик на канале `post.{ulid}` получил `RECEIVED PostStatusChanged: {"post_ulid":"…","status":"active"}`.
> **Осталось ручное (браузер):** две вкладки с постом, DMail и очередь модерации — этих событий в UI пока нет (Actions Фазы 6 и страницы AI-Фазы 7). Для браузера нужен воркер: локально `QUEUE_CONNECTION=database`, а Horizon в Docker работает только с Redis — на время проверки запускать `php artisan queue:work --queue=default` (или переключить стек на Redis).

---
