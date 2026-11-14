# AI-фаза 3 — Eloquent-модели (Laravel 13: PHP-атрибуты)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 3». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 3. Eloquent-модели (Laravel 13: PHP-атрибуты)

> Для каждой модели: `$fillable`, `$casts` (jsonb → array, tsvector → не кастить), ULID-трейт, связи, скоупы.
> **Использовать PHP-атрибуты Laravel 13** там, где это уместно: `#[Fillable([...])]`, `#[Hidden([...])]`, `#[Table('...')]` вместо свойств.

- [ ] `User` (profile, settings, posts, comments, favorites, dmail, roles) — ⏳ связи профиля/настроек/чёрного списка/подписок/ipLogs/bans/records готовы (батч A); `posts`, `comments`, `favorites`, `dmails` — в батчах B/C
- [x] `UserProfile`, `UserSetting`, `UserBlacklistedTag`, `TagSubscription` — батч A (2026-11-14)
- [x] `IpLog`, `Ban`, `IpBan`, `UserRecord` — батч A (2026-11-14)

> **Соглашения батча A (действуют для всей фазы):**
> - публичный ULID — трейт `App\Models\Concerns\HasPublicUlid` (пишет колонку `ulid`, PK остаётся bigint; `HasUlids` Laravel не подходит);
> - нативные `text[]` — каст `App\Casts\PostgresArray` (Laravel не умеет `text[]`: стандартный `array`-каст сериализует в JSON и PostgreSQL его отвергает);
> - у моделей с `created_at` без `updated_at` — `public const UPDATED_AT = null`;
> - все связи имеют generic-аннотации (`@return BelongsTo<User, $this>`) — требование PHPStan level 7;
> - PHP-атрибуты Laravel 13: `#[Fillable([...])]`; `#[Table]` не нужен — имена таблиц совпадают с конвенцией.
- [ ] `Post` (user, files, votes, favorites, tags, comments, notes, parent, children, pools, flaggedDetails; scopes: `active`, `flagged`, `pending`) — ✅ связи user/files/votes/favorites/tags/parent/children/flaggedDetails и все три скоупа (батч B); `comments`, `notes`, `pools` — батч C
- [x] `PostFile`, `PostVote`, `Favorite`, `PostFrame`, `PostTagHistory`, `FlaggedPostDetail` — батч B (2026-11-14)
- [x] `Tag` (posts; scopes: `byCategory`, `search`) — батч B: `scopeByCategory` реализован, `scopeSearch` — заглушка (поиск через `search_vector` — Фаза 4, псевдокод `docs/pseudocode/Tag/search.md`)
- [x] `TagAlias`, `TagImplication` — батч B (2026-11-14)
- [ ] `Artist`, `ArtistUrl`
- [ ] `Comment`, `CommentFragment`
- [ ] `ForumTopic`, `ForumPost`
- [ ] `Pool`
- [ ] `Note`, `NoteVersion`
- [ ] `Dmail`, `DmailThread`
- [ ] `ModerationAction`
- [ ] `JobTask`
- [ ] `AnalyticsEvent`, `AnalyticsDailyAggregate`
- [ ] `History`, `HistoryChange`

> **`PostFile`** — тип `type` (original|preview|sample|frame) отражает артефакты, сгенерированные медиа-стеком (1.4). Для видео `sample` — WebM-транскод, `preview` — кадр-обложка. Для анимаций `frame` — кадры из `sliceAnimation`.

**Приёмка фазы 3:** для каждой модели — Pest-тест на создание через factory + проверку связей.

---
