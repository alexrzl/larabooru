# Фаза 12 — Production deployment

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 12). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 12. Production deployment

- [ ] Multi-stage Docker-образ (без dev-зависимостей, PHP 8.3+, с медиа-бинарниками)
- [ ] Nginx: gzip/brotli, WebSocket-proxy, кэш статики
- [ ] Supervisor: Horizon + Reverb + queue workers
- [ ] **Backup PostgreSQL:** `pg_dump` ежедневно + WAL-архивация (или managed PG с авто-бэкапами)
- [ ] Backup `storage/app/media` — rsync / rclone
- [x] `docs/deploy.md` + runbook инцидентов — **сделано в батче 3.1 пост-ревью (2026-11-24)**
- [ ] Sentry + health-check + алерты
- [ ] SSL: Let's Encrypt (certbot) или Traefik auto-TLS

**Приёмка фазы 12:** staging идентичен prod, деплой из CI одной командой, откат — по тегу.

---

**Батч 3.1 пост-ревью (2026-11-24) — что уже есть в контуре** (`docker-compose.prod.yml`, `docker/php/entrypoint.sh`):

- prod-стадия образа собирается из чистого клона: стадия `assets` ставит Node и собирает фронтенд
  внутри сборки (`public/build` в git не хранится); в prod попадает только результат;
- entrypoint: ожидание БД → `migrate --force` → `storage:link` → `optimize` (кэши config/route/view/events) →
  публикация `public/` в общий том → `exec php-fpm`; миграции выполняет только сервис `app`;
- healthcheck у всех шести сервисов, `nginx` стартует после `condition: service_healthy` у `app`;
- наружу опубликован только nginx (`${APP_PORT}`), внутренние порты (postgres/redis/reverb) закрыты;
- секреты — `.env.production` (шаблон `.env.production.example`), пароли БД/Redis обязательны (`${VAR:?}`);
- Horizon и Reverb работают отдельными контейнерами (функциональный эквивалент Supervisor;
  решение «оставить так или перейти на Supervisor» — за владельцем);
- медиа — том `media` (в проде заменяется на диск/сетевой том).

**Осталось по фазе:** очистка `-dev`-пакетов и пиннинг образов (батч 3.4), gzip/brotli и кэш статики
в nginx (батч 3.3), Sentry-алерты, SSL, бэкапы PG и медиа по расписанию, деплой из CI и
«staging идентичен prod» — после решения по хостингу (ADR-0015).

---
