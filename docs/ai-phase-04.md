# AI-фаза 4 — Factories и Seeders

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 4». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 4. Factories и Seeders

### 4.1. Factories
- [ ] `UserFactory`, `UserProfileFactory`, `UserSettingFactory`
- [ ] `PostFactory` (состояния `withFiles`, `withTags`, `flagged`, `withVideo`)
- [ ] `PostFileFactory`
- [ ] `TagFactory` (по категориям), `TagAliasFactory`, `TagImplicationFactory`
- [ ] `ArtistFactory`
- [ ] `CommentFactory`
- [ ] `ForumTopicFactory`, `ForumPostFactory`
- [ ] `PoolFactory`
- [ ] `NoteFactory`
- [ ] `DmailFactory`, `DmailThreadFactory`
- [ ] `JobTaskFactory`
- [ ] `AnalyticsEventFactory`

### 4.2. Seeders
- [ ] `RoleAndPermissionSeeder` (роли: guest, user, moderator, admin + разрешения — по `TZ_DEVELOPER.md`, раздел 5.2)
- [ ] `TagCategorySeeder` (обязательные категории: general, artist, copyright, character, meta)
- [ ] `TestDataSeeder` (dev: 10 пользователей, 50 постов, 20 тегов, 5 пулов)

**Приёмка фазы 4:** `php artisan db:seed --class=TestDataSeeder` наполняет БД; factories используются в тестах без ошибок.

---
