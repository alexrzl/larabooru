# AI-фаза 2 — Миграции БД (PostgreSQL)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 2». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 2. Миграции БД (PostgreSQL)

> Создаются строго по схеме из `TZ_DEVELOPER.md`, раздел 4.
> Каждая таблица — отдельная миграция. Порядок — с учётом внешних ключей.
> Все индексы (GIN, BRIN, btree) создаются в той же миграции, что и таблица.

### 2.1. Пользователи и доступ ✅ (2026-11-14)
- [x] `users` (расширенная: `name`, `email`, `password`, `locale`, `last_logged_in_at`, timestamps) — добавлено в существующую миграцию стартера: `locale` (varchar(5), default `'ru'`), `last_logged_in_at` (timestamp null)
- [x] `user_profiles` (`user_id`, `avatar_path`, `bio`) — `unique(user_id)` + FK cascade, поля nullable
- [x] `user_settings` (`user_id`, `per_page`, `default_image_size`, `show_samples`, `hide_ads`, `receive_dmails`, `comment_filter`) — дефолты как в оригинальном Moebooru: `20` / `sample` / `true` / `false` / `true` / `''`
- [x] `user_blacklisted_tags` (`id`, `user_id`, `tags`) — `tags` — нативный `text[]` (TZ_AI 0.2, TZ_DEVELOPER 4.1) + GIN-индекс
- [x] `tag_subscriptions` (`id`, `ulid`, `user_id`, `name`, `tag_query`, `cached_post_ids` jsonb, `is_visible_on_profile`) — `cached_post_ids` jsonb, `is_visible_on_profile` default false
- [x] `ip_logs` (`id`, `user_id`, `ip_addr`, `created_at`) — append-only (только `created_at`), FK `set null`, индексы `(user_id, created_at)` и `ip_addr`
- [x] `bans` (`id`, `user_id`, `reason`, `expires_at`, `banned_by`, `created_at`) — FK `user_id` cascade, `banned_by` set null, индекс `(user_id, expires_at)`
- [x] `ip_bans` (`id`, `ip_addr`, `reason`, `expires_at`, `banned_by`, `created_at`) — `unique(ip_addr)`, `banned_by` set null
- [x] `user_records` (`id`, `user_id`, `reported_by`, `is_positive`, `body`, `created_at`) — FK cascade / set null, индекс `user_id`
- [x] Добавить поля для Passkeys, если решено на Фазе 0 (таблица `passkeys` из Fortify) — таблица есть из starter kit (ADR-0012: создаётся, фича выключена)

> **Согласованные соглашения (2026-11-14, действуют для всей фазы):**
> - **Временные метки** — по спискам этого файла: у сущностей `timestamps()`, у append-only записей (`ip_logs`, `bans`, `ip_bans`, `user_records`, `post_tag_histories`, `moderation_actions`, `analytics_events`, `histories`, `history_changes`, `comments`, `forum_posts`, `dmails`) только `created_at` (уточнение к 4.1).
> - **ON DELETE** — `cascade` для «принадлежащих» строк, `set null` для необязательных ссылок; у логов аудита (`analytics_events`, `histories`, `history_changes`) FK нет.
> - **Техника:** Laravel умеет `jsonb()` и `tsvector()`, но не умеет `text[]`, `CHECK` и индексы GIN/BRIN — они создаются сырым `DB::statement` в той же миграции.

### 2.2. Посты и медиа ✅ (2026-11-14)
- [x] `posts` (см. схему в `TZ_DEVELOPER.md`, раздел 4.2) — все 23 колонки эталона, схема сверена запросом к `information_schema`
  - [x] Поле `tags_array text[]` (нативный массив) — `NOT NULL DEFAULT '{}'`
  - [x] Поле `search_vector tsvector`
  - [x] Поле `tags_string text` — `NOT NULL DEFAULT ''` (формат — ADR-0010)
  - [x] GIN-индексы на `tags_array` и `search_vector` (+ `md5`/`ulid` unique, btree `(status, created_at DESC)`, `user_id`, `parent_id`)
- [x] `post_files` (`id`, `post_id`, `type`, `disk`, `path`, `width`, `height`, `size`, `crc32`, `metadata` jsonb) — CHECK `type IN (original|preview|sample|frame)`, индекс `(post_id, type)`
- [x] `post_votes` (`id`, `user_id`, `post_id`, `score`, timestamps, unique(user_id, post_id)) — `score` smallint default 1
- [x] `favorites` (`id`, `user_id`, `post_id`, `created_at`, unique(user_id, post_id)) — append-only
- [x] `post_frames` (`id`, `post_id`, `frame_index`, `is_active`, `file_path`, `width`, `height`) — индекс `(post_id, frame_index)`
- [x] `post_tag_histories` (`id`, `post_id`, `user_id`, `tags_before text[]`, `tags_after text[]`, `created_at`) — append-only, индекс `(post_id, created_at)`
- [x] `flagged_post_details` (`id`, `post_id`, `user_id`, `reason`, `is_resolved`, `resolved_by`, `resolved_at`) — + `created_at` (в списке не указан, но нужен для очереди модерации), индекс `is_resolved`

### 2.3. Теги ✅ (2026-11-14)
- [x] `tags` (`id`, `name` unique, `slug` unique, `category`, `post_count`, `safe_post_count`, `cached_related` jsonb, `cached_related_expires_at`, `is_ambiguous`, `search_vector` tsvector) — CHECK категории (`general|artist|copyright|character|meta`), btree `category` и `post_count DESC`
  - [x] GIN-индекс на `search_vector`
- [x] `post_tag` (связующая: `post_id`, `tag_id`, PK на пару, индексы на оба) — PK `(post_id, tag_id)` + отдельный индекс `tag_id`
- [x] `tag_aliases` (`id`, `name`, `alias_id`, `is_pending`, `creator_id`, `reason`, `created_at`) — FK `alias_id → tags(id)` cascade, `creator_id` set null, индекс `is_pending`
- [x] `tag_implications` (`id`, `predicate_id`, `consequent_id`, `is_pending`, `creator_id`, `reason`, `created_at`) — обе ссылки → `tags(id)` cascade, индекс `is_pending`

> **Отклонения/уточнения батча B:** `posts.created_at/updated_at` созданы через `timestamps()` (nullable в Laravel, в 4.2 указано `not null`); добавлен индекс `posts(parent_id)` (в 4.5 не указан, нужен для self-FK); у `post_files` поля `width/height/size/crc32/metadata` nullable; GIN на `post_tag_histories.tags_before/tags_after` не создан (4.1 упоминает массивы с GIN, но чек-лист 4.5 их не требует).

### 2.4. Художники ✅ (2026-11-14)
- [x] `artists` (`id`, `ulid`, `name`, `alias_id`, `group_id`, `updater_id`, timestamps) — `alias_id` и `group_id` — self-FK на `artists(id)` `SET NULL` (согласовано), `updater_id` → users `SET NULL`, индекс `name`
- [x] `artist_urls` (`id`, `artist_id`, `url`, `normalized_url`) — FK cascade, `url` — text, индекс `normalized_url`

### 2.5. Комментарии и форум ✅ (2026-11-14)
- [x] `comments` (`id`, `ulid`, `post_id`, `user_id`, `body`, `ip_addr`, `is_spam`, `search_vector` tsvector, `created_at`) — append-only, FK `post_id` cascade / `user_id` set null, индекс `(post_id, created_at)`
  - [x] GIN-индекс на `search_vector`
- [x] `comment_fragments` (`id`, `comment_id`, `source_lang`, `target_lang`, `body`) — FK cascade, индекс `(comment_id, target_lang)`
- [x] `forum_topics` (`id`, `ulid`, `title`, `creator_id`, `is_sticky`, `is_locked`, `response_count`, `search_vector` tsvector, `created_at`) — индекс `(is_sticky, created_at)`
  - [x] GIN-индекс на `search_vector`
- [x] `forum_posts` (`id`, `ulid`, `topic_id`, `parent_id`, `creator_id`, `body`, `search_vector` tsvector, `created_at`) — self-FK `parent_id` set null, индекс `(topic_id, created_at)`
  - [x] GIN-индекс на `search_vector`

### 2.6. Пулы ✅ (2026-11-14)
- [x] `pools` (`id`, `ulid`, `name`, `description`, `user_id`, `is_public`, `post_count`, `search_vector` tsvector, timestamps) — `is_public` default true, индекс `name`
  - [x] GIN-индекс на `search_vector`
- [x] `pool_post` (`id`, `pool_id`, `post_id`, `sequence`, unique(pool_id, post_id)) — плюс индексы `(pool_id, sequence)` и `post_id`

### 2.7. Заметки ✅ (2026-11-14)
- [x] `notes` (`id`, `ulid`, `post_id`, `user_id`, `version`, `is_active`, `type`, `geometry` jsonb, `body`, `search_vector` tsvector, timestamps) — CHECK `type IN (rectangle|point|polygon|link)` (ADR-0011), индекс `(post_id, is_active)`
  - [x] GIN-индекс на `geometry` (jsonb_path_ops)
  - [x] GIN-индекс на `search_vector`
- [x] `note_versions` (`id`, `note_id`, `version`, `user_id`, `geometry` jsonb, `body`, `ip_addr`, `created_at`) — append-only, FK cascade / set null, индекс `(note_id, version)`

### 2.8. DMail ✅ (2026-11-14)
- [x] `dmail_threads` (`id`, `ulid`, `subject`, `creator_id`, `created_at`) — FK creator set null
- [x] `dmails` (`id`, `ulid`, `thread_id`, `from_id`, `to_id`, `body`, `has_seen`, `created_at`) — FK thread cascade, `from_id`/`to_id` set null, индекс `(to_id, has_seen)` (4.5)

### 2.9. Модерация ✅ (2026-11-14)
- [x] `moderation_actions` (`id`, `actor_id`, `action`, `subject_type`, `subject_id`, `reason`, `metadata` jsonb, `created_at`) — полиморфные `subject_type`/`subject_id` без FK (аудит), индексы `(subject_type, subject_id)` и `(actor_id, created_at)`

### 2.10. Задачи ✅ (2026-11-14)
- [x] `job_tasks` (`id`, `ulid`, `user_id`, `type`, `status`, `progress`, `data` jsonb, `error_message`, timestamps) — `status` без CHECK (полный список в ТЗ не задан), `progress` default 0, индекс `(user_id, status)`

### 2.11. Аналитика ✅ (2026-11-14)
- [x] `analytics_events` (`id`, `event_type`, `user_id`, `session_hash`, `subject_type`, `subject_id`, `properties` jsonb, `ip_hash`, `created_at`) — FK нет (аудит), индекс `event_type`
  - [x] BRIN-индекс на `created_at`
- [x] `analytics_daily_aggregates` (`id`, `date`, `metric`, `dimension`, `value`, unique(date, metric, dimension)) — `dimension` NOT NULL DEFAULT `''` (иначе unique не дедуплицирует NULL), `value` bigint default 0

### 2.12. История ✅ (2026-11-14)
- [x] `histories` (`id`, `user_id`, `group_by_id`, `group_by_table`, `aux` jsonb, `created_at`) — FK нет (аудит), индексы `(group_by_table, group_by_id)` и `(user_id, created_at)`
- [x] `history_changes` (`id`, `history_id`, `column_name`, `remote_id`, `table_name`, `value`, `previous_id`, `value_array` jsonb) — FK только на `histories` (cascade), `remote_id`/`previous_id` без FK, индекс `history_id`

### 2.13. Триггеры и функции PostgreSQL (заготовки) ✅ (2026-11-14)
- [x] Функция `update_post_search_vector()` — заготовка с телом `RETURN NEW` (логику пишет разработчик на Фазе 4)
- [x] Триггер `posts_search_vector_trigger` (заготовка)
- [x] Триггер `comments_search_vector_trigger` (заготовка)
- [x] Триггер `forum_posts_search_vector_trigger` (заготовка)
- [x] Аналогичные триггеры для `tags`, `pools`, `notes` — `update_{comment,forum_topic,forum_post,tag,pool,note}_search_vector()` + одноимённые триггеры
- [x] Все триггеры — `BEFORE INSERT OR UPDATE` (одна миграция `2026_11_14_150800_create_search_vector_triggers.php`)

**Приёмка фазы 2:** `php artisan migrate:fresh` проходит без ошибок ✅ (**46 миграций**) · схема `posts` проверена запросами к `information_schema`/`pg_indexes`/`pg_constraint` (эквивалент `\d+ posts`: `tags_array text[]`, `search_vector tsvector`, GIN-индексы) ✅ · `\di`-эквивалент: все индексы перечислены ✅ · `php artisan test` — 54 passed · `pint --test` — 122 файла ✅.

> Литеральная проверка `\d+ posts` в psql возможна в Docker-контейнере (`docker compose exec postgres psql -U larabooru -d larabooru_develop -c '\d+ posts'`); локально psql не установлен, поэтому использованы запросы к системным каталогам PostgreSQL.

---
