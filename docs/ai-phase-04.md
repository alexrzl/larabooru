# AI-фаза 4 — Factories и Seeders

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 4». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 4. Factories и Seeders

### 4.1. Factories ✅ (2026-11-15)

> Все 37 фабрик созданы ещё в AI-Фазе 3 (по одной на модель). В этой фазе добавлены недостающие состояния `PostFactory` и смоук-тест «каждая фабрика создаёт запись».

- [x] `UserFactory`, `UserProfileFactory`, `UserSettingFactory` — из AI-Фазы 3 (+ `unverified()`, `withTwoFactor()` у `UserFactory`)
- [x] `PostFactory` — состояния `withFiles()` (post_files: original/preview/sample по путям ADR-0019), `withTags()`, `flagged()`, `withVideo()` (mp4-оригинал, jpg-кадр, webm-сэмпл) + `pending()`, `unlisted()`, `private()`
- [x] `PostFileFactory` — состояния `preview()`, `sample()`
- [x] `TagFactory` (по категориям `category()`), `TagAliasFactory` (+`approved()`), `TagImplicationFactory` (+`approved()`)
- [x] `ArtistFactory`, `ArtistUrlFactory`
- [x] `CommentFactory` (+`spam()`), `CommentFragmentFactory`
- [x] `ForumTopicFactory` (+`sticky()`), `ForumPostFactory`
- [x] `PoolFactory` (+`private()`), `PoolPostFactory`
- [x] `NoteFactory` (+`link()`), `NoteVersionFactory`
- [x] `DmailFactory` (+`seen()`), `DmailThreadFactory`
- [x] `JobTaskFactory` (+`failed()`)
- [x] `AnalyticsEventFactory`, `AnalyticsDailyAggregateFactory`
- [x] Остальные фабрики моделей AI-Фазы 3: `UserBlacklistedTagFactory`, `TagSubscriptionFactory`, `IpLogFactory`, `BanFactory` (+`expired()`), `IpBanFactory`, `UserRecordFactory` (+`negative()`), `PostVoteFactory` (+`down()`), `FavoriteFactory`, `PostFrameFactory`, `PostTagHistoryFactory`, `FlaggedPostDetailFactory` (+`resolved()`), `ModerationActionFactory` (+`forPost()`), `HistoryFactory`, `HistoryChangeFactory`

**Тесты батча A:** `tests/Feature/Factories/FactoryStatesTest.php` — 5 passed (состояния `withFiles`/`withVideo`, статусы/видимость/теги, категории тегов, смоук «все 37 фабрик создают запись»).

### 4.2. Seeders
- [ ] `RoleAndPermissionSeeder` (роли: guest, user, moderator, admin + разрешения — по `TZ_DEVELOPER.md`, раздел 5.2)
- [ ] `TagCategorySeeder` (обязательные категории: general, artist, copyright, character, meta)
- [ ] `TestDataSeeder` (dev: 10 пользователей, 50 постов, 20 тегов, 5 пулов)

**Приёмка фазы 4:** `php artisan db:seed --class=TestDataSeeder` наполняет БД; factories используются в тестах без ошибок.

---
