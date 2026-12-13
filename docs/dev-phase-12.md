# Фаза 12 — Production deployment

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 12). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 12. Production deployment

- [x] Multi-stage Docker-образ (без dev-зависимостей, PHP 8.3+, с медиа-бинарниками) — волна 5 (`68d8a37`)
- [x] Nginx: gzip/brotli, WebSocket-proxy, кэш статики — gzip включён в `docker/nginx/default.conf`
      (волна 5); на VPS-стенде — отдельный чек-лист ниже
- [x] Supervisor: Horizon + Reverb + queue workers — на VPS системный Supervisor,
      в Docker-контуре — отдельные контейнеры (решение зафиксировано в батче 3.1)
- [ ] **Backup PostgreSQL:** `pg_dump` ежедневно + WAL-архивация (или managed PG с авто-бэкапами)
- [ ] Backup `storage/app/media` — rsync / rclone
- [x] `docs/deploy.md` + runbook инцидентов — **сделано в батче 3.1 пост-ревью (2026-11-24)**
- [ ] Sentry + health-check + алерты — интеграция есть (`sentry/sentry-laravel`,
      `@sentry/svelte`), DSN и правила алертов — `docs/plan-wave-37.md` §1.4
- [ ] SSL: Let's Encrypt (certbot) или Traefik auto-TLS — `TODO.md`, план следующего захода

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

**Осталось по фазе:** DSN/алерты Sentry (интеграция уже в коде — `docs/plan-wave-37.md` §1.4),
SSL, ежедневные бэкапы PG и медиа, внешний uptime-монитор, деплой из CI и «staging идентичен prod» —
после решения по хостингу (ADR-0015). Пиннинг образов, security-слой Debian и gzip в Docker-контуре
закрыты волной 5 (2026-11-29, `68d8a37`), Trivy — 0 HIGH/CRITICAL.

---

## Стенд на VPS без Docker (2026-11-27 → 2026-11-28)

Отдельный контур для проверки правок владельцем: `http://lb.antipin.net` (IP `195.208.94.21`),
код — `/var/www/larabooru`, БД `larabooru`, пользователь `www-data`, PHP-FPM 8.5.

- [x] VPS Ubuntu 26.04 (1 vCPU / 2 ГБ / 20 ГБ): PHP 8.5 + imagick/intl/pgsql/redis, PostgreSQL 16 (PGDG), Redis 8, nginx 1.28, ImageMagick 7, ffmpeg
- [x] Supervisor: Horizon (очереди) + Reverb (WebSocket), cron `schedule:run`
- [x] Nginx: PHP-FPM, `client_max_body_size 520M`, `location ^~ /media/` на Laravel, WebSocket-proxy `/app/` → Reverb (CSP `connect-src 'self'` не пускает внешний порт)
- [x] Health-check: `/up` (Laravel) и `/health` (JSON без деталей); smoke-проверка в деплой-скрипте
- [x] Домен `lb.antipin.net`: `server_name` в nginx, `APP_URL`, `REVERB_ALLOWED_ORIGINS`, пересборка ассетов; клиентский WS-адрес с волны 5 — runtime (`meta name="reverb-config"`), `VITE_REVERB_*` больше не нужны
- [x] Приватный репозиторий + read-only deploy key (`/root/.ssh/larabooru_deploy`), деплой: `git reset --hard` → `npm ci && npm run build` → `composer install --no-dev` → `artisan optimize` → тесты до отключения dev-зависимостей → smoke
- [x] **Волны 0–3 ревью 2026-11-28 выложены на стенд (2026-11-29, `9bb5b97`)**: бэкап `/var/backups/larabooru/db-20261129T062955Z.dump`, миграция индекса жалоб применена, build + `artisan optimize`, рестарт Horizon/Reverb/FPM; smoke и Playwright — в `docs/PROGRESS.md`. Скрипт деплоя — `/root/deploy-rev03.sh` (maintenance → reset → composer → npm ci → build → migrate → optimize → restarts → up)
- [ ] SSL (Let's Encrypt) — в [`TODO.md`](../TODO.md), высокий приоритет
- [x] **Волны 4–7 на стенд — выложено 2026-12-01 (`68484a2 → 25f2a11`).** Скрипт —
      `larabooru.develop/scripts/deploy-stand.sh`, runbook — [`docs/deploy-stand.md`](deploy-stand.md).
      Бэкап `db-20261201T185626Z.dump`; `migrate` — «Nothing to migrate» (индексы применены
      в заходе `68484a2`), build 94 ассета, `ASSET_URL=/` + `APP_VERSION`, smoke 8/8,
      `responsive` 4/4 против живого стенда, WS `/app/` — 101, ошибок и 5xx нет.
      Откат — `bash /root/deploy-stand.sh --ref <prev-sha>`.
- [ ] **gzip на VPS-nginx:** в `server {}` — `gzip on; gzip_vary on; gzip_min_length 1024;
      gzip_types text/css application/javascript application/json image/svg+xml;` →
      `nginx -t && systemctl reload nginx`; проверка — `curl -H 'Accept-Encoding: gzip' -D - -o /dev/null
      http://lb.antipin.net/build/assets/app-*.js | grep -i content-encoding`.
      **2026-12-13: проверено — gzip на стенде не включён** (план следующего захода)
- [ ] Бэкапы PostgreSQL и медиа — вне задачи стенда (сейчас только дамп при выкладке;
      ежедневные бэкапы — план следующего захода)
- [ ] Sentry и алерты — вне задачи стенда (DSN пуст, SDK выключен; план — `docs/plan-wave-37.md` §1.4)

---
