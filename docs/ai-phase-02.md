# AI-фаза 2 — Миграции БД (PostgreSQL)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 2». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 2. Миграции БД (PostgreSQL)

> Создаются строго по схеме из `TZ_DEVELOPER.md`, раздел 4.
> Каждая таблица — отдельная миграция. Порядок — с учётом внешних ключей.
> Все индексы (GIN, BRIN, btree) создаются в той же миграции, что и таблица.

### 2.1. Пользователи и доступ
- [ ] `users` (расширенная: `name`, `email`, `password`, `locale`, `last_logged_in_at`, timestamps)
- [ ] `user_profiles` (`user_id`, `avatar_path`, `bio`)
- [ ] `user_settings` (`user_id`, `per_page`, `default_image_size`, `show_samples`, `hide_ads`, `receive_dmails`, `comment_filter`)
- [ ] `user_blacklisted_tags` (`id`, `user_id`, `tags`)
- [ ] `tag_subscriptions` (`id`, `ulid`, `user_id`, `name`, `tag_query`, `cached_post_ids` jsonb, `is_visible_on_profile`)
- [ ] `ip_logs` (`id`, `user_id`, `ip_addr`, `created_at`)
- [ ] `bans` (`id`, `user_id`, `reason`, `expires_at`, `banned_by`, `created_at`)
- [ ] `ip_bans` (`id`, `ip_addr`, `reason`, `expires_at`, `banned_by`, `created_at`)
- [ ] `user_records` (`id`, `user_id`, `reported_by`, `is_positive`, `body`, `created_at`)
- [ ] Добавить поля для Passkeys, если решено на Фазе 0 (таблица `passkeys` из Fortify)

### 2.2. Посты и медиа
- [ ] `posts` (см. схему в `TZ_DEVELOPER.md`, раздел 4.2)
  - [ ] Поле `tags_array text[]` (нативный массив)
  - [ ] Поле `search_vector tsvector`
  - [ ] Поле `tags_string text`
  - [ ] GIN-индексы на `tags_array` и `search_vector`
- [ ] `post_files` (`id`, `post_id`, `type`, `disk`, `path`, `width`, `height`, `size`, `crc32`, `metadata` jsonb)
- [ ] `post_votes` (`id`, `user_id`, `post_id`, `score`, timestamps, unique(user_id, post_id))
- [ ] `favorites` (`id`, `user_id`, `post_id`, `created_at`, unique(user_id, post_id))
- [ ] `post_frames` (`id`, `post_id`, `frame_index`, `is_active`, `file_path`, `width`, `height`)
- [ ] `post_tag_histories` (`id`, `post_id`, `user_id`, `tags_before text[]`, `tags_after text[]`, `created_at`)
- [ ] `flagged_post_details` (`id`, `post_id`, `user_id`, `reason`, `is_resolved`, `resolved_by`, `resolved_at`)

### 2.3. Теги
- [ ] `tags` (`id`, `name` unique, `slug` unique, `category`, `post_count`, `safe_post_count`, `cached_related` jsonb, `cached_related_expires_at`, `is_ambiguous`, `search_vector` tsvector)
  - [ ] GIN-индекс на `search_vector`
- [ ] `post_tag` (связующая: `post_id`, `tag_id`, PK на пару, индексы на оба)
- [ ] `tag_aliases` (`id`, `name`, `alias_id`, `is_pending`, `creator_id`, `reason`, `created_at`)
- [ ] `tag_implications` (`id`, `predicate_id`, `consequent_id`, `is_pending`, `creator_id`, `reason`, `created_at`)

### 2.4. Художники
- [ ] `artists` (`id`, `ulid`, `name`, `alias_id`, `group_id`, `updater_id`, timestamps)
- [ ] `artist_urls` (`id`, `artist_id`, `url`, `normalized_url`)

### 2.5. Комментарии и форум
- [ ] `comments` (`id`, `ulid`, `post_id`, `user_id`, `body`, `ip_addr`, `is_spam`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`
- [ ] `comment_fragments` (`id`, `comment_id`, `source_lang`, `target_lang`, `body`)
- [ ] `forum_topics` (`id`, `ulid`, `title`, `creator_id`, `is_sticky`, `is_locked`, `response_count`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`
- [ ] `forum_posts` (`id`, `ulid`, `topic_id`, `parent_id`, `creator_id`, `body`, `search_vector` tsvector, `created_at`)
  - [ ] GIN-индекс на `search_vector`

### 2.6. Пулы
- [ ] `pools` (`id`, `ulid`, `name`, `description`, `user_id`, `is_public`, `post_count`, `search_vector` tsvector, timestamps)
  - [ ] GIN-индекс на `search_vector`
- [ ] `pool_post` (`id`, `pool_id`, `post_id`, `sequence`, unique(pool_id, post_id))

### 2.7. Заметки
- [ ] `notes` (`id`, `ulid`, `post_id`, `user_id`, `version`, `is_active`, `type`, `geometry` jsonb, `body`, `search_vector` tsvector, timestamps)
  - [ ] GIN-индекс на `geometry` (jsonb_path_ops)
  - [ ] GIN-индекс на `search_vector`
- [ ] `note_versions` (`id`, `note_id`, `version`, `user_id`, `geometry` jsonb, `body`, `ip_addr`, `created_at`)

### 2.8. DMail
- [ ] `dmail_threads` (`id`, `ulid`, `subject`, `creator_id`, `created_at`)
- [ ] `dmails` (`id`, `ulid`, `thread_id`, `from_id`, `to_id`, `body`, `has_seen`, `created_at`)

### 2.9. Модерация
- [ ] `moderation_actions` (`id`, `actor_id`, `action`, `subject_type`, `subject_id`, `reason`, `metadata` jsonb, `created_at`)

### 2.10. Задачи
- [ ] `job_tasks` (`id`, `ulid`, `user_id`, `type`, `status`, `progress`, `data` jsonb, `error_message`, timestamps)

### 2.11. Аналитика
- [ ] `analytics_events` (`id`, `event_type`, `user_id`, `session_hash`, `subject_type`, `subject_id`, `properties` jsonb, `ip_hash`, `created_at`)
  - [ ] BRIN-индекс на `created_at`
- [ ] `analytics_daily_aggregates` (`id`, `date`, `metric`, `dimension`, `value`, unique(date, metric, dimension))

### 2.12. История
- [ ] `histories` (`id`, `user_id`, `group_by_id`, `group_by_table`, `aux` jsonb, `created_at`)
- [ ] `history_changes` (`id`, `history_id`, `column_name`, `remote_id`, `table_name`, `value`, `previous_id`, `value_array` jsonb)

### 2.13. Триггеры и функции PostgreSQL (заготовки)
- [ ] Функция `update_post_search_vector()` — обновление `search_vector` из `tags_string` + `source` (заполнит разработчик, миграция создаёт заглушку)
- [ ] Триггер `posts_search_vector_trigger` (заготовка)
- [ ] Триггер `comments_search_vector_trigger` (заготовка)
- [ ] Триггер `forum_posts_search_vector_trigger` (заготовка)
- [ ] Аналогичные триггеры для `tags`, `pools`, `notes`

**Приёмка фазы 2:** `php artisan migrate:fresh` проходит без ошибок. `\d+ posts` в psql показывает `tags_array text[]`, `search_vector tsvector` и GIN-индексы. `\di` перечисляет все индексы.

---
