# Фаза 5 — Real-time (Reverb ^1.11)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 5). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус 2026-11-17:** закрыты 5.2 (каналы) и часть 5.4 (клиентский слой). Каналы с авторизацией и клиентский Echo-слой написаны AI **по явному решению человека** (ADR-0021 п. 9), хотя ADR-0003 п. 8 отводил AI только пустую заготовку `routes/channels.php`. События, троттлинг и Reverb-деплой (5.1, 5.3, 5.5) остаются разработчику.

### ФАЗА 5. Real-time (Reverb ^1.11) 🔗

#### 5.1. Broadcast-события (13 — эталон: раздел 6 ТЗ + ADR-0021)
> Перечень приведён к таблице каналов раздела 6 (ADR-0021, 2026-11-17). В прежней редакции чек-листа были `PostUploaded` (остаётся доменным не-broadcast событием для аналитики) и `PostProcessed` (не создаётся вовсе), а отсутствовали `PostScoreChanged`, `CommentFlagged`, `AnalyticsUpdated`, `JobFailed`.

- [ ] `CommentPosted`, `NoteUpdated`, `PostStatusChanged`, `PostScoreChanged` — канал `post.{postUlid}`
- [ ] `ForumReplyPosted` — `forum.topic.{topicUlid}`
- [ ] `PostFlagged`, `CommentFlagged` — `moderation.queue`
- [ ] `DmailReceived`, `TagSubscriptionMatch`, `UserBanned` — `user.{userId}`
- [ ] `JobProgressUpdated` — `user.{userId}.jobs`
- [ ] `AnalyticsUpdated`, `JobFailed` — `admin.dashboard`
- [ ] `presence.online` (`join` / `leave`) — presence-колбэки Echo, отдельных классов PHP не требуют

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

#### 5.3. Реализация
> Payload'ы `broadcastWith()` — строго по таблице раздела 6 ТЗ (ADR-0021); `broadcastAs()` не переопределяется (имя события = basename класса). События публичных каналов отправляются только для постов с `visibility = public|unlisted` (ADR-0020/ADR-0021).

- [ ] Broadcasting driver = `reverb`
- [ ] События через `ShouldBroadcast` + `broadcastOn()` + `broadcastAs()` + `broadcastWith()`
- [ ] Троттлинг для `PostScoreChanged` (раз в 5 сек через delayed job)

#### 5.4. Svelte (частично — 2026-11-17)
> Готовы транспортные примитивы и общий layout; подписки на страницах (`posts/Show`, `forum/Show`, админка) появятся вместе со страницами — AI-Фаза 7.

- [x] `composables/useEcho.ts` — обёртка с автоотпиской, типы для событий (`subscribeEcho` + `useEcho`)
- [x] `composables/usePresence.ts` — счётчик онлайн
- [x] `stores/notifications.ts` — счётчик DMail + тосты
- [ ] Подписка на `post.{ulid}` в `pages/posts/Show.svelte` — страницы ещё нет (AI-Фаза 7)
- [ ] Подписка на `forum.topic.{ulid}` в `pages/forum/Show.svelte` — страницы ещё нет (AI-Фаза 7)
- [ ] Подписка на `user.{id}.jobs` в админке и на странице загрузки — страниц ещё нет (AI-Фаза 7)
- [ ] Подписка на `moderation.queue` в `pages/admin/flagged/Index.svelte` — страницы ещё нет (AI-Фаза 7)
- [x] Инициализация Echo в `app.ts`: `window.Echo = createEcho()` (без `VITE_REVERB_APP_KEY` — `null`, страницы работают)

**Дополнительно (сверх чек-листа):** типы payload'ов всех 13 событий — `resources/js/types/events.ts` (+ имена каналов); подписка на `user.{id}` в `layouts/AppLayout.svelte` (тост «новое сообщение»); ключ `common.dmail_received` в `lang/ru|en/common.php`; `laravel-echo ^2.6.3`, `pusher-js ^8.6.0` в `package.json`.

#### 5.5. Reverb deployment
- [x] Docker-сервис `reverb` — объявлен в `docker-compose.yml` ещё в Фазе 1 (порт 8080, `php artisan reverb:start`)
- [ ] Nginx: WebSocket-proxy `/app/*` → Reverb
- [ ] Redis pub/sub для горизонтального масштабирования Reverb
- [ ] TLS (wss://) в prod

**Приёмка фазы 5:** открыты две вкладки с постом — комментарий в первой появляется во второй без перезагрузки; DMail приходит в real-time; очередь модерации обновляется у всех модераторов.

> Приёмка ручная и **не пройдена**: требует событий (5.1) и страниц (AI-Фаза 7). Локально Reverb не поднимается (нужен Docker-стек), плюс в локальном `.env` не выставлен `BROADCAST_CONNECTION=reverb` (сейчас драйвер — `log`).

---
