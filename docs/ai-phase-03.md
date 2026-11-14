# AI-фаза 3 — Eloquent-модели (Laravel 13: PHP-атрибуты)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 3». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 3. Eloquent-модели (Laravel 13: PHP-атрибуты)

> Для каждой модели: `$fillable`, `$casts` (jsonb → array, tsvector → не кастить), ULID-трейт, связи, скоупы.
> **Использовать PHP-атрибуты Laravel 13** там, где это уместно: `#[Fillable([...])]`, `#[Hidden([...])]`, `#[Table('...')]` вместо свойств.

- [x] `User` (profile, settings, posts, comments, favorites, dmail, roles) — все связи: профиль/настройки/чёрный список/подписки/ipLogs/bans/records (A), posts/favorites (B), comments (C), `dmailsSent`/`dmailsReceived` (D); `roles` — трейт spatie `HasRoles`
- [x] `UserProfile`, `UserSetting`, `UserBlacklistedTag`, `TagSubscription` — батч A (2026-11-14)
- [x] `IpLog`, `Ban`, `IpBan`, `UserRecord` — батч A (2026-11-14)

> **Соглашения батча A (действуют для всей фазы):**
> - публичный ULID — трейт `App\Models\Concerns\HasPublicUlid` (пишет колонку `ulid`, PK остаётся bigint; `HasUlids` Laravel не подходит);
> - нативные `text[]` — каст `App\Casts\PostgresArray` (Laravel не умеет `text[]`: стандартный `array`-каст сериализует в JSON и PostgreSQL его отвергает);
> - у моделей с `created_at` без `updated_at` — `public const UPDATED_AT = null`;
> - все связи имеют generic-аннотации (`@return BelongsTo<User, $this>`) — требование PHPStan level 7;
> - PHP-атрибуты Laravel 13: `#[Fillable([...])]`; `#[Table]` не нужен — имена таблиц совпадают с конвенцией.
- [x] `Post` (user, files, votes, favorites, tags, comments, notes, parent, children, pools, flaggedDetails; scopes: `active`, `flagged`, `pending`) — ✅ полностью (батчи B+C): все связи + три скоупа, `pools()` через pivot-модель `PoolPost` (`'pivot'` generic)
- [x] `PostFile`, `PostVote`, `Favorite`, `PostFrame`, `PostTagHistory`, `FlaggedPostDetail` — батч B (2026-11-14)
- [x] `Tag` (posts; scopes: `byCategory`, `search`) — батч B: `scopeByCategory` реализован, `scopeSearch` — заглушка (поиск через `search_vector` — Фаза 4, псевдокод `docs/pseudocode/Tag/search.md`)
- [x] `TagAlias`, `TagImplication` — батч B (2026-11-14)
- [x] `Artist`, `ArtistUrl` — батч C (2026-11-14): self-связи `alias`/`group`, `updater`, `urls`
- [x] `Comment`, `CommentFragment` — батч C (2026-11-14)
- [x] `ForumTopic`, `ForumPost` — батч C (2026-11-14): self-связь `parent`/`children`
- [x] `Pool` — батч C (2026-11-14): + модель `PoolPost` (pivot с `sequence` и собственным `id`) и `posts()` с `orderBy('pool_post.sequence')`
- [x] `Note`, `NoteVersion` — батч C (2026-11-14): `geometry` jsonb (формат 7.3), константы типов, `versions`
- [x] `Dmail`, `DmailThread` — батч D (2026-11-14): `sender`/`recipient`, `thread`/`dmails`, `has_seen`
- [x] `ModerationAction` — батч D: полиморфный `subject` (morphTo), `actor`
- [x] `JobTask` — батч D: `ulid`, `progress`/`data` casts, константы `STATUS_PENDING`/`STATUS_FAILED`
- [x] `AnalyticsEvent`, `AnalyticsDailyAggregate` — батч D: `properties` jsonb, `date` cast
- [x] `History`, `HistoryChange` — батч D: полиморфный `groupBy` (`group_by_table`/`group_by_id`), `changes()`, `value_array` jsonb

> **Соглашение батча D:** полиморфные ссылки в БД хранят **имена таблиц**, а не FQCN классов — в `AppServiceProvider` зарегистрирован `Relation::enforceMorphMap()` (`posts`, `comments`, `tags`, `notes`, `pools`, `artists`, `users`, `dmails`, `forum_topics`). Это же правило действует для `moderation_actions.subject_type`.

> **`PostFile`** — тип `type` (original|preview|sample|frame) отражает артефакты, сгенерированные медиа-стеком (1.4). Для видео `sample` — WebM-транскод, `preview` — кадр-обложка. Для анимаций `frame` — кадры из `sliceAnimation`.

**Приёмка фазы 3:** для каждой модели — Pest-тест на создание через factory + проверку связей.

**Статус: закрыта 2026-11-14.** 31 модель в 4 батчах (A — пользователи/доступ, B — посты/медиа/теги, C — художники/комментарии/форум/пулы/заметки, D — DMail/модерация/задачи/аналитика/история), 39 Pest-тестов:
`tests/Feature/Models/{UserModelsTest,PostModelsTest,CommunityModelsTest,AdminModelsTest}.php`.
Проверки на закрытии: `php artisan test` — **117 passed** (444 assertions) · PHPStan level 7 — 0 ошибок · `pint --test` — 211 файлов.

---
