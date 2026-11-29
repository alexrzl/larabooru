# larabooru — имиджборд (Laravel 13 + Svelte 5 + Inertia 3 + PostgreSQL 16)

Рабочий проект комплекта ТЗ. Мастер-документы (`TZ_AI.md`, `TZ_DEVELOPER.md`, `docs/`) лежат
уровнем выше — **источник истины**; здесь только код и инструкции по запуску.

## Стек

| Слой      | Технологии                                                                                                |
| --------- | --------------------------------------------------------------------------------------------------------- |
| Backend   | Laravel 13, PHP 8.3+ (проверено на 8.4), PostgreSQL 16 (`text[]`, `jsonb`, `tsvector`, GIN/BRIN), Redis 7 |
| Frontend  | Svelte 5 (runes) + Inertia 3 + Tailwind 4 + shadcn-svelte (bits-ui), Vite, Wayfinder-роуты                |
| Real-time | Laravel Reverb + Redis pub/sub (13 событий, каналы раздела 6 ТЗ)                                          |
| Медиа     | spatie/laravel-medialibrary, Intervention Image (Imagick), FFmpeg/ffprobe                                 |
| Очереди   | Redis + Horizon                                                                                           |
| Прочее    | Sanctum (API v1), spatie/laravel-permission (RBAC), Fortify (auth), Pest, PHPStan level 7, Pint           |

## Требования

- PHP **8.3+** с расширениями: `pdo_pgsql`, `imagick`, `fileinfo`, `exif`, `intl`, `zip`, `pcntl`, `posix`
- Composer 2, Node **22+** (npm), PostgreSQL 16 и Redis 7 (или Docker)
- Бинарники `ffmpeg`/`ffprobe` — для видео и GIF

## Быстрый старт (Docker-стек, рекомендуется)

```bash
# из корня репозитория (стек и БД живут в WSL/WSL2)
cd larabooru.develop
cp .env.example .env                 # если файла .env ещё нет: без него APP_KEY останется пустым
docker compose up -d                 # app, nginx (8000), postgres, redis, horizon, reverb, scheduler, vite, mailpit
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed   # TestDataSeeder: 10 пользователей, 50 постов, 20 тегов
```

Приложение: <http://localhost:8000> · Mailpit (письма): <http://localhost:8025> · Vite: 5173 · Reverb: 8080.

`vendor`, `node_modules` и рантайм-кэши живут в томах (D6 ревью 2026-11-28: bind-mount
Windows давал 5–17 с на страницу). После изменения `composer.lock`/`package-lock.json`
переустановите их: `make deps`. Планировщик — сервис `scheduler` (`php artisan schedule:work`).

Письма по умолчанию уходят в `file` (`.eml` в `storage/app/mail`). Чтобы смотреть их в Mailpit,
поставьте `MAIL_MAILER=mailpit` в `.env` и перезапустите сервис: `docker compose restart app`.

Prod-образ собирается из чистого клона: ассеты собирает стадия `assets` внутри `docker build`,
заранее `npm run build` не нужен. Клиентский Reverb-конфиг приходит с сервера
(`<meta name="reverb-config">`), а не запекается в бандл — один образ для dev и prod.

Порты стека опубликованы **только на loopback** (`127.0.0.1`): nginx 8000, Vite 5173, Reverb 8080,
Mailpit 8025/1025, Redis 6379 (с паролем `REDIS_PASSWORD`), БД — `${DB_PORT_HOST:-5433}`
(поменяйте `DB_PORT_HOST` в `.env`, если порт занят локальным PostgreSQL). Контейнерные креды БД —
`POSTGRES_USER`/`POSTGRES_PASSWORD` (не `DB_USERNAME`/`DB_PASSWORD` — те для запуска на хосте).

Полезные команды:

```bash
docker compose exec app php artisan test          # тесты (БД larabooru_develop_test, dev-данные не трогаются)
docker compose exec app php artisan migrate:fresh --seed
docker compose logs -f app
make up | make down | make shell                 # если используете Makefile из корня
```

## Запуск без Docker

```bash
cp .env.example .env
php artisan key:generate
# укажите в .env: DB_*, REDIS_*, MAIL_MAILER (см. ниже)
php artisan migrate --seed
npm install
npm run dev            # vite dev-сервер
php artisan serve      # http://127.0.0.1:8000
php artisan horizon    # очереди (опционально: отдельный терминал)
php artisan reverb:start
```

### Если проект лежит на диске Windows/WSL (`/mnt/d`)

В WSL polling включается автоматически: `vite.config.ts` определяет окружение по `/proc/version`.
Если dev-сервер работает в Docker, а проект — на Windows-диске, включите его вручную:

```
VITE_USE_POLLING=true   # в .env — прокидывается в сервис vite через docker-compose.yml
```

После правки `.env` перезапустите dev-сервер: `docker compose restart vite` (при запуске на хосте — `npm run dev`).

## Почта (три режима)

| Режим                 | Настройка                                               | Куда попадают письма                                 |
| --------------------- | ------------------------------------------------------- | ---------------------------------------------------- |
| `file` (по умолчанию) | `MAIL_MAILER=file`, `MAIL_FILE_PATH=storage/app/mail`   | `.eml` файлы по датам, открываются почтовым клиентом |
| `mailpit`             | `MAIL_MAILER=mailpit` (сервис из `docker compose`)      | веб-интерфейс <http://localhost:8025>                |
| `smtp`                | `MAIL_MAILER=smtp` + `MAIL_HOST/PORT/USERNAME/PASSWORD` | реальная отправка (staging/prod, SPF/DKIM)           |

## API v1

- Токен: `POST /api/v1/auth/login` (email+пароль) → `Authorization: Bearer …`; abilities: `posts.read`,
  `posts.write`, `tags.write`, `notes.write`, `dmail`, `admin`.
- Лимиты: `api` 60/мин по IP, `api-authenticated` 300/мин, `upload` 10/час (60/час стаффу), `search` 30/мин,
  `comment` 20/час, `login` 5/мин по email+IP.
- Документация: каталог [`../docs/api-v1.md`](../docs/api-v1.md), машиночитаемая спецификация —
  `GET /api/v1/openapi.json`, HTML-таблица — `GET /docs` (в prod доступ только админу).

## Развёртывание (prod-контур)

Отдельный контур для сервера: `docker-compose.prod.yml` (app, nginx, horizon, reverb, postgres, redis),
entrypoint применяет миграции и собирает кэши, наружу смотрит только nginx.

```bash
cp .env.production.example .env.production     # заполнить APP_KEY, пароли, домен
chmod 600 .env.production
docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
```

Полный runbook (первый запуск, обновление, откат, бэкапы, TLS, troubleshooting) — [`../docs/deploy.md`](../docs/deploy.md).

## Роли и доступ

`guest → user → moderator → admin` (spatie/laravel-permission). Проверки — Policies + атрибуты
`#[Authorize]`; в админке доступны пользователи, баны, IP-баны, жалобы, задачи очереди, аналитика, настройки.
Тестовые аккаунты после сидинга (`SEED_TEST_DATA=true`, пароль у всех `password`):
админ `test@example.com` и герои `raziel@example.com` (admin), `kain@example.com` (moderator),
`moebius@example.com`, `vorador@example.com`, `janos@example.com`, `catherine@example.com` (user).
Набор воспроизводим — `DemoUsersSeeder` (вызывается из `DatabaseSeeder`, идемпотентен).

## Тесты и проверки

```bash
php artisan test                         # Pest, ~555 тестов
php artisan test --coverage --min=70     # покрытие (CI-порог)
./vendor/bin/pint --test                 # стиль кода
./vendor/bin/phpstan analyse             # статический анализ (level 7)
npm run types:check                      # svelte-check (TS)
npm run check                            # vp check: форматирование + линт
npm run build                            # сборка фронтенда
php artisan app:check-translations       # все $t('…') есть в ru и en
```

CI (GitHub Actions, `.github/workflows/tests.yml`) прогоняет Pint, PHPStan, Pest с покрытием, TS-check,
сборку фронтенда и сборку prod-образа.

## Аналитика и производительность

- События собираются сервисом `App\Services\Analytics\AnalyticsService` (очередь `analytics`), агрегируются
  ночью в 03:00 в `analytics_daily_aggregates`; дашборд — `/admin/analytics` (период, серии, топы).
- Внешняя аналитика (Plausible/Umami) подключается только в prod: `ANALYTICS_EXTERNAL_*`.
- В local включены стражи: `Model::preventLazyLoading()` (N+1 падает ошибкой) и лог запросов дольше
  `SLOW_QUERY_MS` в `storage/logs/laravel.log`.

## Известные ловушки

1. **Две PostgreSQL.** Стек Docker (в WSL) использует свою БД. `php artisan` на Windows ходит в другую базу —
   миграции/сиды для проверки UI выполняйте внутри контейнера (`docker compose exec app …`).
2. **Права медиа.** Файлы в `storage/app/media` пишутся от root, php-fpm работает под `www-data`;
   при 404 на `/media/...` — `chown -R www-data:www-data storage/app/media`.
3. **`lang/{locale}/auth.php` полностью заменяет** стандартный файл Laravel — штатные ключи
   `failed`/`password`/`throttle` должны оставаться в нём.
4. **Действия (`Actions`) объявлены `final`** — подменить их моком нельзя; делегирование проверяется
   статически и поведенчески.
5. **Pest:** у `expect('…')->toContain($a, $b)` второй аргумент — ещё одна подстрока, а не сообщение об ошибке.
6. **Статические маршруты раньше динамических** (`tags/autocomplete` до `tags/{slug}`), иначе путь
   перехватывается.

## Статус и документация

- Прогресс по фазам, «что в работе», открытые вопросы — [`../docs/PROGRESS.md`](../docs/PROGRESS.md).
- Контракт Inertia-props — [`../docs/props-contract.md`](../docs/props-contract.md).
- Каталог API — [`../docs/api-v1.md`](../docs/api-v1.md); псевдокод для разработчика — `../docs/pseudocode/`.
- Деплой в prod: хостинг ещё не выбран (ADR-0015), поэтому в CI job деплоя выключен — включим на Фазе 12.
