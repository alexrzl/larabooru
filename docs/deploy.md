# Развёртывание (prod-контур)

Источник: `TZ_DEVELOPER.md` ФАЗА 12, `docs/dev-phase-12.md`, ADR-0015 (окружения и хостинг).
Контур собран в батче **3.1** пост-ревью 2026-11-23 (`docker-compose.prod.yml`, `docker/php/entrypoint.sh`).

## Что входит в контур

| Сервис | Роль | Наружу |
|---|---|---|
| `nginx` | единственная точка входа: статика из тома `public`, PHP — через FastCGI | `${APP_PORT}` (по умолчанию 8001) |
| `app` | php-fpm; entrypoint применяет миграции, `storage:link`, кэши (`RUN_MIGRATIONS=true`) | нет |
| `horizon` | очереди (Redis) | нет |
| `reverb` | WebSocket (порт 8080 внутри сети) | нет |
| `postgres` | PostgreSQL 16, том `postgres-data` | нет |
| `redis` | сессии/кэш/очередь, `--requirepass` | нет |

Код и собранные ассеты — **внутри образа** (стадия `assets` собирает фронтенд при сборке,
стадия `prod` кладёт `public/build`); bind-mount проекта в prod нет. Медиа — том `media`.
Секреты — `.env.production` (в git не попадает).

## Первый запуск

1. **Хост** (ADR-0015): Linux + Docker Engine и Compose v2, ≥2 ГБ RAM, домен и TLS-терминатор
   (внешний прокси или блок `listen 443 ssl` в `docker/nginx/default.conf`, он закомментирован).
2. **Секреты:**
   ```bash
   cp .env.production.example .env.production
   php artisan key:generate --show        # локально или в любом контейнере с образом
   # вписать APP_KEY, APP_URL, DB_PASSWORD, REDIS_PASSWORD, MAIL_*, REVERB_*
   chmod 600 .env.production
   ```
   Без `DB_PASSWORD`/`REDIS_PASSWORD` контур **не стартует** — так задумано (`${VAR:?}`).
3. **Сборка и запуск:**
   ```bash
   docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
   ```
   `--env-file` обязателен: из него Compose берёт пароли для сервисов `postgres`/`redis`.
   Без локальной сборки — образ из GHCR по digest:
   ```bash
   APP_IMAGE=ghcr.io/<owner>/larabooru@sha256:<digest> \
     docker compose --env-file .env.production -f docker-compose.prod.yml up -d
   ```
4. **Проверка:**
   ```bash
   docker compose --env-file .env.production -f docker-compose.prod.yml ps   # все healthy
   curl -fsS "http://localhost:${APP_PORT:-8001}/up"      # liveness Laravel
   curl -fsS "http://localhost:${APP_PORT:-8001}/health"  # БД/Redis/диск/очередь
   docker compose --env-file .env.production -f docker-compose.prod.yml logs app | head -40
   ```
   В логах `app` должны быть строки `[entrypoint]`: ожидание БД → `применяем миграции` →
   `собираем кэши` → `запускаем: php-fpm`.
5. **Один раз после первого старта — базовые справочники и первый администратор**
   (идемпотентно; без ролей RBAC пуст и права не работают):
   ```bash
   dc="docker compose --env-file .env.production -f docker-compose.prod.yml"
   $dc exec app php artisan db:seed --class=RoleAndPermissionSeeder --force
   $dc exec app php artisan db:seed --class=TagCategorySeeder --force
   $dc exec -e ADMIN_EMAIL=admin@example.com -e ADMIN_PASSWORD='сильный-пароль' \
     app php artisan db:seed --class=AdminUserSeeder --force
   ```
   `AdminUserSeeder` читает `ADMIN_EMAIL`/`ADMIN_PASSWORD`/`ADMIN_NAME` из окружения; без
   `ADMIN_PASSWORD` он генерирует пароль и печатает его один раз. Запуск идемпотентен:
   повторный вызов не создаёт дубликат, а обновляет пароль.
   **Почему не `tinker`:** в prod-образе нет dev-зависимостей (`laravel/tinker`,
   `fakerphp/faker`), поэтому `artisan tinker` и тестовые сидеры там недоступны
   (`TestDataSeeder` падает на `fake()`). Администратора создаёт сидер.
   **После добавления нового сидера нужен пересбор образа:** autoload в образе
   зафиксирован (`composer dump-autoload --classmap-authoritative`), и класс,
   скопированный в работающий контейнер, не найдётся.

## Обновление версии

```bash
git pull
docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
```
Entrypoint применит новые миграции и пересоберёт кэши; nginx подхватит новую статику из тома
`public` (том обновляется при каждом старте `app`).

**Откат:** запустить предыдущий образ (`APP_IMAGE=…@sha256:<старый digest>`) и, если миграции
несовместимы, `docker compose … exec app php artisan migrate:rollback --step=1`.

## Бэкапы (выполнить после выбора хостинга)

- **PostgreSQL:** ежедневный `pg_dump` + WAL-архивация (или managed-PG с авто-бэкапами):
  `docker compose … exec -T postgres pg_dump -U "$DB_USERNAME" "$DB_DATABASE" | gzip > backup.sql.gz`
- **Медиа:** синхронизация тома `media` (`rsync`/`rclone`) — файлы невосстановимы из БД.
- Раз в квартал — проверка восстановления на staging.

## TLS, домен, real-time

- `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`, `REVERB_SCHEME=https`, `VITE_REVERB_SCHEME=https`.
- Reverb наружу не публикуется: WebSocket идёт через nginx (`location /app/` в `docker/nginx/default.conf`).
- При внешнем TLS-терминаторе приложение уже доверяет прокси (`trustProxies(at: '*')` в `bootstrap/app.php`)
  и получает клиентский IP из `X-Forwarded-For`, который nginx прокидывает в FastCGI (батч 3.3);
  внешний прокси обязан передавать `X-Forwarded-For`/`X-Forwarded-Proto`, иначе лимиты и логи
  будут считать все запросы одним клиентом. Заголовок `Host` валидируется (`trustHosts`), абсолютные
  ссылки строятся от `APP_URL`.
- **PostgreSQL:** встроенный в контур `postgres` TLS не отдаёт — `DB_SSLMODE=prefer` (значение по
  умолчанию). Если БД внешняя и managed с сертификатом — поставьте `DB_SSLMODE=require`
  (или `verify-full`) в `.env.production`; иначе миграции упадут с
  `server does not support SSL, but SSL was required`.

## Наблюдаемость

- `/up` — liveness (используется healthcheck'ом nginx), `/health` — БД/Redis/диск/очередь.
- `docker compose … ps` — состояние healthcheck'ов; `logs -f app|horizon|reverb`.
- Horizon UI — только стаффу (`/horizon`, гейт `viewHorizon`).
- Sentry: `SENTRY_LARAVEL_DSN` в `.env.production` (алерты и трассировка — после выбора хостинга).

## Что осталось вне контура (зависит от хостинга, ADR-0015)

- Supervisor для Horizon + Reverb — сейчас это отдельные контейнеры (эквивалент по смыслу);
- сертификаты Let's Encrypt/certbot и автопродление;
- регулярные бэкапы по расписанию и алерты;
- деплой из CI одной командой (job в `.github/workflows/tests.yml` закомментирован до ADR-0015).

## Если что-то не работает

| Симптом | Причина и что смотреть |
|---|---|
| Кнопка «Войти» ничего не делает, вход не проходит | Куки сессии отдаются с флагом `Secure`, а стенд открыт по `http://` — браузер их не сохраняет, POST `/login` падает по CSRF. Для локальной проверки по http: `SESSION_SECURE_COOKIE=false` (в бою за TLS — `true`) |
| `app` не становится `healthy` | логи `app`: БД недоступна (проверить `DB_*`, `REDIS_PASSWORD`) или миграции упали |
| nginx отдаёт 502 | `app` ещё не поднялся: nginx ждёт `condition: service_healthy`; смотреть логи app |
| Статика 404 | том `public` пуст — entrypoint не смог скопировать (`docker compose … logs app`) |
| Письма не уходят | `MAIL_*` в `.env.production`, для локальной проверки — `MAIL_MAILER=log` |
| Очереди стоят | `horizon` unhealthy: `REDIS_PASSWORD`, логи `horizon` |
| «The environment file is invalid!» | `.env.production` скопирован из шаблона с пустыми значениями, где нужны кавычки |
