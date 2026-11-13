-- Инициализация dev-БД (TZ_DEVELOPER.md 1.4.4, docs/dev-phase-01.md 1.1.5).
-- Выполняется один раз при первом старте контейнера postgres
-- (/docker-entrypoint-initdb.d). Для локальной БД расширение создаётся вручную:
--   psql -U raziel -d moebooru_develop -c 'CREATE EXTENSION IF NOT EXISTS pg_trgm;'

CREATE EXTENSION IF NOT EXISTS pg_trgm;
