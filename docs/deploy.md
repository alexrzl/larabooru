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
   Ключи Reverb генерируются один раз на окружение (D12 ревью 2026-11-28):
   ```bash
   openssl rand -hex 16   # REVERB_APP_ID
   openssl rand -hex 16   # REVERB_APP_KEY
   openssl rand -hex 32   # REVERB_APP_SECRET
   ```
   Пустой `REVERB_APP_KEY` при `BROADCAST_CONNECTION=reverb` останавливает entrypoint
   с понятным сообщением: раньше Reverb молча завершался и real-time не работал.
   `REVERB_PUBLIC_*` оставьте пустыми — клиент подключается к тому же origin
   (nginx проксирует `/app/`); отдельный WS-домен задаётся явно.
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
   curl -fsS "http://localhost:${APP_PORT:-8001}/health"  # БД/Redis/диск/очередь + версия
   curl -fsS -H 'Accept-Encoding: gzip' -D - -o /dev/null \
     "http://localhost:${APP_PORT:-8001}/build/manifest.json" | grep -i content-encoding  # gzip
   docker compose --env-file .env.production -f docker-compose.prod.yml logs app | head -40
   ```
   `ASSET_URL=/` в `.env.production` даёт корне-относительные ссылки на ассеты:
   страница не теряет CSS/JS при открытии по IP или другому домену (D13).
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

- `APP_URL=https://…`, `REVERB_SCHEME=https`. **`SESSION_SECURE_COOKIE`:** в бою
  переменную не задавайте — `config/session.php` включит `Secure` сам при
  `APP_ENV=production`; явный `false` допустим только для локального http-контура
  (`:8001`), иначе браузер не сохранит куку и вход не пройдёт (D11).
- Клиентский адрес WS не собирается на этапе `npm run build`: сервер отдаёт его
  в `<meta name="reverb-config">` из `REVERB_PUBLIC_*` (D9), поэтому один образ
  годится для dev и prod. Пустые значения — тот же origin, nginx проксирует `/app/`.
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

## Версия и стейл-образ (D3)

Сборка не должна «незаметно» отставать от `main`. В `.env.production` задавайте
`APP_VERSION` (git sha или тег) — он виден в `GET /health` и в подвале страниц:

```bash
APP_VERSION=$(git rev-parse --short HEAD)
docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
curl -fsS "http://localhost:${APP_PORT:-8001}/health" | jq .version
```

Если `version` не совпадает с ожидаемым коммитом — образ собран из старого
дерева/кэша: пересоберите `--no-cache --pull` или запустите образ по digest
(`APP_IMAGE=…@sha256:…`). CI публикует образ только из тега/коммита.

## Redis: цикл рестартов после жёсткой остановки (D1)

`redis` с `appendonly yes` не стартует на повреждённом AOF и уходит в
`Restarting`, из-за чего не поднимаются app/horizon/reverb. В dev AOF отключён
(сессии/кэш/очередь эфемерны), в prod — `appendfsync everysec` и
`stop_grace_period: 30s`. Если цикл всё же случился:

```bash
docker compose -f docker-compose.prod.yml stop app horizon reverb
docker run --rm -i -v larabooru-prod_redis-data:/data redis:7 \
  sh -c "printf 'y\n' | redis-check-aof --fix /data/appendonlydir/appendonly.aof.manifest"
docker compose --env-file .env.production -f docker-compose.prod.yml up -d
```

Перед выключением Docker Desktop сначала `docker compose stop`, потом закрывать
Desktop — иначе запись AOF обрывается.

## Наблюдаемость

- `/up` — liveness (используется healthcheck'ом nginx), `/health` — БД/Redis/диск/очередь
  и `version` (`APP_VERSION`).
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
| Страница без CSS/JS, в консоли CSP про `build/assets` | ссылки на ассеты абсолютные, а страница открыта по другому хосту. В `.env.production` — `ASSET_URL=/` (D13), затем `optimize` |
| `REVERB_APP_KEY пуст…` в логах `app` | сгенерируйте ключи Reverb (`openssl rand -hex 16`) и перезапустите контур (D12) |
| Real-time не работает, в консоли CSP `connect-src` | CSP не разрешил WS-origin. В prod клиент идёт на тот же origin (`/app/`), проверьте `nginx` и `REVERB_ALLOWED_ORIGINS`; для отдельного WS задайте `REVERB_PUBLIC_*` (D10) |
| `redis` в `Restarting` | повреждён AOF — см. раздел «Redis: цикл рестартов» (D1) |
| Счётчики тегов нулевые, ночью ничего не происходит | не запущен `scheduler`-сервис: `docker compose … logs scheduler`, `php artisan schedule:list` (D2) |
| `version` в `/health` старее ожидаемого | стейл-образ: пересобрать `--no-cache --pull` или запустить по digest (D3) |

## Sentry и мониторинг (план волны 37 §1.4)

- **Backend:** `SENTRY_LARAVEL_DSN` (секрет окружения), `SENTRY_ENVIRONMENT=production`,
  `SENTRY_RELEASE` (deploy пишет sha — совпадает с `/health`),
  `SENTRY_TRACES_SAMPLE_RATE=0.1`, `SENTRY_SEND_DEFAULT_PII=false` (e-mail/IP не отправляем).
- **Проверка:** `php artisan sentry:test`; событие в Sentry должно иметь тот же
  `release`, что `GET /health`.
- **Frontend:** `VITE_SENTRY_DSN` (пусто → SDK не грузится вообще),
  `VITE_SENTRY_TRACES_SAMPLE_RATE`, `VITE_SENTRY_RELEASE`; после сборки проверить
  консоль и тестовую JS-ошибку.
- **Алерты Sentry:** new issue, error rate > 1% за 5 минут, 5xx, failed jobs.
- **Внешний uptime:** `GET /health` раз в минуту, алерт при не-200; получатель — владелец.
