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

### 4.2. Seeders ✅ (2026-11-15)

- [x] `RoleAndPermissionSeeder` — создан ранее (Фаза 2 разработчика, ADR-0018): 4 роли в БД + 41 разрешение, идемпотентен. **Уточнение:** роль `guest` в БД не создаётся — по ADR-0002/0018 гость = отсутствие роли, его права лежат в `RoleAndPermissionSeeder::GUEST_PERMISSIONS` и проверяются гейтами.
- [x] `TagCategorySeeder` — канонический набор тегов по всем пяти категориям (11 тегов: `1girl`/`solo`/`long_hair`/`cat_ears`, `sample_artist`, `original`/`touhou`, `hakurei_reimu`, `highres`/`absurdres`). Идемпотентен (`updateOrCreate`). Категории — не таблица, а `CHECK` на `tags.category`, поэтому сидер наполняет теги каждой категории.
- [x] `TestDataSeeder` — dev-данные: **10 пользователей** (1 админ, 2 модератора, остальные user), **50 постов** (5 видео-постов, статусы active/pending/flagged, видимости public/unlisted/private), **20 тегов**, **5 пулов** + связи (`post_tag`, `pool_post` с `sequence`, комментарии, избранное, голоса, счётчики `favorites_count`/`score`/`post_count`).
  - Два режима: по умолчанию метаданные + строки `post_files` (быстро, ~3 с); `SEED_WITH_MEDIA=true` — генерирует реальные изображения (640×480, Imagick) и прогоняет штатный `ProcessUploadedPostJob` (конверсии preview/sample, кадры, `post_files`).
  - Флаги вынесены в `config/seeding.php` (`SEED_TEST_DATA`, `SEED_WITH_MEDIA`); `DatabaseSeeder` вызывает `TestDataSeeder` только при `SEED_TEST_DATA=true`.
- [x] Подключение: `DatabaseSeeder` → `RoleAndPermissionSeeder` + `TagCategorySeeder` (всегда), `TestDataSeeder` — по флагу.

**Тесты батча B:** `tests/Feature/Seeders/TestDataSeederTest.php` — 3 passed (идемпотентность `TagCategorySeeder`, полный набор данных с ролями/связями/сортировкой тегов по ADR-0010, режим с медиа через штатный пайплайн).

**Приёмка фазы 4:** ✅ `php artisan db:seed --class=TestDataSeeder` — 50 постов, 150 строк `post_files`, 20 тегов, 5 пулов, 46 комментариев, 95 избранного, 144 связи `post_tag` за ~3 с; `SEED_WITH_MEDIA=true` — пост `640x480`, `files=[original,preview,sample]`. Все 37 фабрик используются в тестах без ошибок.

---
