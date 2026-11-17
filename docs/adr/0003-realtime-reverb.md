# ADR-0003. Real-time: Laravel Reverb и каналы/события

- **Статус:** принято
- **Дата:** 2026-11-13
- **Пункты Фазы 0:** «Создать ADR: real-time (Reverb)», «Утвердить список broadcast-каналов и событий (раздел 6)»
- **Источник:** `TZ_DEVELOPER.md` 1.1, 6, Фаза 5 (5.1–5.5); `TZ_AI.md` Фаза 1.2, Фаза 8
- **Связанные:** ADR-0002 (RBAC — права на private-каналы)

## Контекст

Имиджборду нужны живые обновления: комментарии и заметки на странице поста, ответы в форуме, входящие DMail, очередь модерации, прогресс длительных задач и счётчик онлайна. Требуется решение по транспорту (свой WebSocket-сервер или внешний сервис), по хостингу процесса и по неизменяемому списку каналов/событий, на который будут опираться и Svelte, и PHP.

## Решение

1. **Транспорт:** Laravel Reverb (`^1.11`), broadcasting driver = `reverb`; на клиенте — Laravel Echo. Внешние сервисы (Pusher, Ably) не используются.
2. **Масштабирование:** Redis pub/sub — для нескольких инстансов Reverb; в prod обязателен TLS (`wss://`), Nginx проксирует WebSocket `/app/*` → Reverb.
3. **Развёртывание:** отдельный Docker-сервис `reverb` (Фаза 5.5, Фаза 12). Публичный порт наружу не выставляется — только через Nginx.
4. **Список каналов и событий (раздел 6) принимается как эталон и не меняется без нового ADR:**

| Канал | Тип | События |
|-------|-----|---------|
| `presence.online` | presence | `join`, `leave` |
| `user.{userId}` | private | `DmailReceived`, `TagSubscriptionMatch`, `UserBanned` |
| `user.{userId}.jobs` | private | `JobProgressUpdated` |
| `post.{postUlid}` | public | `CommentPosted`, `NoteUpdated`, `PostStatusChanged`, `PostScoreChanged` |
| `forum.topic.{topicUlid}` | public | `ForumReplyPosted` |
| `moderation.queue` | private | `PostFlagged`, `CommentFlagged` |
| `admin.dashboard` | private | `AnalyticsUpdated`, `JobFailed` |

5. **Классы событий (Фаза 5.1):** `PostUploaded`, `PostProcessed`, `PostFlagged`, `PostStatusChanged`, `CommentPosted`, `NoteUpdated`, `ForumReplyPosted`, `DmailReceived`, `TagSubscriptionMatch`, `JobProgressUpdated`, `UserBanned` — реализуются через `ShouldBroadcast` + `broadcastOn()` + `broadcastAs()` + `broadcastWith()`.
   > ⚠️ **Уточнено [ADR-0021](0021-realtime-event-payloads.md) (2026-11-17):** этот перечень расходился с таблицей п. 4 (эталон). Канонический список — 13 событий таблицы раздела 6; `PostUploaded` и `PostProcessed` как broadcast-события не создаются, payload'ы `broadcastWith()` — в разделе 6 (`TZ_DEVELOPER.md`).
6. **Авторизация private-каналов** — в `routes/channels.php`; `moderation.queue` — `role:moderator|admin`, `admin.dashboard` — `role:admin` (опирается на ADR-0002).
7. **Троттлинг:** `PostScoreChanged` отправляется не чаще одного раза в 5 секунд (через delayed job) — «broadcast только для важных событий» (1.2).
8. **Границы AI:** AI создаёт только пустую заготовку `routes/channels.php` (AI-Фаза 8); настройка Reverb, события, listener'ы, Nginx и TLS — зона разработчика.
   > ⚠️ **Уточнено [ADR-0021](0021-realtime-event-payloads.md) п. 9 (2026-11-17):** решением человека AI выполнил `routes/channels.php` **с авторизацией каналов** и клиентский Echo-слой; серверная часть (события, троттлинг, driver, Nginx, TLS, Redis pub/sub) остаётся разработчику.

## Последствия

- Каналы `post.{ulid}` и `forum.topic.{ulid}` публичные: в них нельзя передавать приватные данные (IP, e-mail, скрытые поля) — только то, что и так видно на странице.
- Имена каналов и событий попадают в Svelte-композаблы (`useEcho.ts`, `usePresence.ts`); переименование = синхронная правка PHP + TS + ADR.
- Reverb добавляет сервис в `docker-compose.yml` и требует Redis на всех окружениях (см. ADR-0015).
- Аналитика (`AnalyticsUpdated`) идёт по тому же транспорту — дашборд админа обновляется без поллинга.

## Альтернативы

| Альтернатива | Почему отклонена |
|--------------|------------------|
| Pusher / Ably (облако) | Внешняя зависимость и оплата по соединениям; данные уходят третьей стороне. |
| Soketi (Node) | Ещё один рантайм в проде при том же результате; Reverb — первый-party Laravel. |
| Polling / SSE | Проще, но нет presence и двусторонних сценариев (очередь модерации, прогресс job). |
| Отказ от real-time на старте | Ломает приёмку Фазы 5 и UX (комментарии/DMail без перезагрузки). |
