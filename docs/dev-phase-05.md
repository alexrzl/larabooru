# Фаза 5 — Real-time (Reverb ^1.11)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 5). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 5. Real-time (Reverb ^1.11) 🔗

#### 5.1. Broadcast-события
- [ ] `PostUploaded`, `PostProcessed`, `PostFlagged`, `PostStatusChanged`
- [ ] `CommentPosted`, `NoteUpdated`
- [ ] `ForumReplyPosted`
- [ ] `DmailReceived`, `TagSubscriptionMatch`, `JobProgressUpdated`, `UserBanned`

#### 5.2. Каналы (`routes/channels.php`)
- [ ] `presence.online` — все авторизованные
- [ ] `user.{userId}` — только сам пользователь
- [ ] `user.{userId}.jobs` — только сам пользователь
- [ ] `post.{postUlid}` — публичный
- [ ] `forum.topic.{topicUlid}` — публичный
- [ ] `moderation.queue` — `role:moderator|admin`
- [ ] `admin.dashboard` — `role:admin`

#### 5.3. Реализация
- [ ] Broadcasting driver = `reverb`
- [ ] События через `ShouldBroadcast` + `broadcastOn()` + `broadcastAs()` + `broadcastWith()`
- [ ] Троттлинг для `PostScoreChanged` (раз в 5 сек через delayed job)

#### 5.4. Svelte
- [ ] `composables/useEcho.ts` — обёртка с автоотпиской, типы для событий
- [ ] `composables/usePresence.ts` — счётчик онлайн
- [ ] `stores/notifications.ts` — счётчик DMail + тосты
- [ ] Подписка на `post.{ulid}` в `pages/posts/Show.svelte`
- [ ] Подписка на `forum.topic.{ulid}` в `pages/forum/Show.svelte`
- [ ] Подписка на `user.{id}.jobs` в админке и на странице загрузки
- [ ] Подписка на `moderation.queue` в `pages/admin/flagged/Index.svelte`
- [ ] Инициализация Echo в `app.ts`: `window.Echo = new Echo({ broadcaster: 'reverb', ... })`

#### 5.5. Reverb deployment
- [ ] Docker-сервис `reverb`
- [ ] Nginx: WebSocket-proxy `/app/*` → Reverb
- [ ] Redis pub/sub для горизонтального масштабирования Reverb
- [ ] TLS (wss://) в prod

**Приёмка фазы 5:** открыты две вкладки с постом — комментарий в первой появляется во второй без перезагрузки; DMail приходит в real-time; очередь модерации обновляется у всех модераторов.

---
