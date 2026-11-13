# AI-фаза 3 — Eloquent-модели (Laravel 13: PHP-атрибуты)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 3». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 3. Eloquent-модели (Laravel 13: PHP-атрибуты)

> Для каждой модели: `$fillable`, `$casts` (jsonb → array, tsvector → не кастить), ULID-трейт, связи, скоупы.
> **Использовать PHP-атрибуты Laravel 13** там, где это уместно: `#[Fillable([...])]`, `#[Hidden([...])]`, `#[Table('...')]` вместо свойств.

- [ ] `User` (profile, settings, posts, comments, favorites, dmail, roles)
- [ ] `UserProfile`, `UserSetting`, `UserBlacklistedTag`, `TagSubscription`
- [ ] `IpLog`, `Ban`, `IpBan`, `UserRecord`
- [ ] `Post` (user, files, votes, favorites, tags, comments, notes, parent, children, pools, flaggedDetails; scopes: `active`, `flagged`, `pending`)
- [ ] `PostFile`, `PostVote`, `Favorite`, `PostFrame`, `PostTagHistory`, `FlaggedPostDetail`
- [ ] `Tag` (posts; scopes: `byCategory`, `search`)
- [ ] `TagAlias`, `TagImplication`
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
