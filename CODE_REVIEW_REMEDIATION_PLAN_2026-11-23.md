# Разбор замечаний ревью и план устранения — проект `larabooru`

**Дата:** 2026-11-23 (вечер)
**Основание:** [`CODE_REVIEW_2026-11-23.md`](CODE_REVIEW_2026-11-23.md) — 74 замечания (9 «Д», 40 «С», 25 «Н»)
**Что сделано в этом документе:** независимая перепроверка замечаний по исходникам (5 параллельных линий: медиа/загрузка, доступ API, конфиги приложения, Docker/CI, санитайзер/тесты/фронт), триаж на **важные / средние / несрочные** и приоритезированный план устранения по волнам и батчам.

**Статус исполнения (обновлено 2026-11-25):**

| Волна | Статус | Коммиты |
|---|---|---|
| **1. Закрыть утечки и поломки** (Д1–Д9, С1*, С4, С6, С9, С10, Н2, Н4, С19, С23) | ✅ **закрыта (7/7 батчей)** | `bd2571c`, `a514e26`, `fb847ff`, `16aa9ee`, `f3c0592`, `318c9d8`, `5f74549` |
| **2. Тестовое окружение и env-контур** (Д9, Н24, С40, Д6, С35, С36, С37) | ✅ **закрыта (2/2 батча)** | `54bcbd6`, `3e7ea69` |
| **3. Развёртывание в Docker** (Д7, Д8, С1, С3 + hardening) | ✅ **закрыта (4/4 батча)** | `73448a5` (3.1), `9e1ed46` (3.2), `d405fbf` (3.3), `883322e` (3.4) |
| **4. Средние: доступ и лимиты** (С2, С5, С7, С8, С11, С12, С13, С14, Н5, Н15) | ✅ **закрыта (2/2 батча)** | `586d812` (4.1), `5981646` (4.2a), `1e11772` (4.2b) |
| **5. Средние: медиа и очереди** (С16, С17, С18, С32, С38, Н8, Н9) | ✅ **закрыта (2/2 батча)** | `f7c6bd1` (5.1), `b761e67` (5.2) |
| **6. Несрочные** (6.1: Н10, Н11, Н12, Н14, С15; 6.2: Н1, Н3, Н6, Н16, Н25; 6.3: Н23, Н13, С22; 6.4: Н7, С20) | ✅ **закрыта (4/4 батча)** | `a1e2abd` (6.1), `c7aced9` (фикс `policy.xml` вне батча), `63139ca` (формат), `b1f24ea` (6.2), `7a1e7c1` (6.3), `e63e61b` (6.4) |

\* С1 закрыт частично: `api-login` уже лимитируется по `email|IP` (батч 1.5), но сам `trustProxies` + проброс `X-Forwarded-For` в nginx — в волне 3.

**Приёмка Волны 1:** полный прогон `php artisan test` — **604 passed** (3051 assertions, 0 падений; было 558 — добавлено 46 тестов), PHPStan level 7 — 0 ошибок, `pint --test` — чисто, `app:check-translations` — 274 ключа без пропусков.

**Приёмка Волны 2:** полный прогон в контейнере **без** `-e`-переопределений — **610 passed** (3072 assertions, 0 падений); маркерный эксперимент Д9 (dev-маркер цел, тестовый уничтожен, dev-БД не тронута); `dotenv`-проба `.env.example` (парсится; контрольный опыт со старой строкой даёт `Encountered unexpected whitespace`); `docker compose config --quiet` — валиден; PHPStan 0; `pint` чисто; `svelte-check` 0/0; `npm run build` — exit 0.

**Приёмка Волны 3:** prod-контур поднимается одной командой (`docker compose --env-file .env.production -f docker-compose.prod.yml up -d`) — 6/6 сервисов healthy, `/up`, `/health`, `/`, `/build/manifest.json` → 200, миграции и кэши (config/events/routes/views CACHED) применяет entrypoint; все порты dev-стека — только loopback, Redis без пароля отвечает `NOAUTH`; `Host: attacker.test` → **400** (доверие к хостам), статика с `Cache-Control: max-age=2592000`, `nonexistent.php` → 404; prod-образ воспроизводим из чистого клона (стадия `assets` собирает фронтенд внутри) и собирается с пиннутыми digest'ами; полный `php artisan test` — **612 passed** (3108 assertions), PHPStan level 7 — 0, `pint` — 540 файлов, `docker compose config` и YAML — валидны.

**Приёмка батча 6.1 (2026-11-25):** полный прогон в контейнере — **651 passed (3275 assertions)**, 0 падений; PHPStan level 7 — 0; `pint --test` — 563 файла; `svelte-check` — 0/0; `vp check` — 0 (43 файла формат / 266 линт); `npm run build` — exit 0; `app:check-translations` — 274 ключа × 2. Новые тесты: `AppearanceThemeTest` +2 (инъекция в cookie, cookie-массив), `ExternalAnalyticsTest` (SRI/allowlist), `AnalyticsTest` (HMAC). Честные оговорки — в `docs/PROGRESS.md` (SRI и allowlist по умолчанию неактивны, JS-ветка покрыта только сборкой).

**Приёмка батча 6.2 (2026-11-25):** полный прогон в контейнере — **654 passed (3287 assertions)**, 0 падений (1354 с); PHPStan level 7 — 0; `pint --test` — 565 файлов; фронтенд не менялся. Новые тесты: `SearchTermTest` (2), `ArtistsApiTest` +1, `ForumReplyApiTest` (автор в БД и в ответе). Находка `composer audit` (6 advisories в `web-auth/webauthn-lib`) вынесена в 6.3.

**Приёмка батча 6.3 (2026-11-25):** полный прогон в контейнере — **660 passed (3296 assertions)**, 0 падений (1344 с); PHPStan 0; `pint --test` — 567 файлов; `svelte-check` 0/0; `vp check` 0; `npm run build` — exit 0; `composer validate` — valid; `composer audit` и `npm audit` — чисто (0). Новые тесты: `ErrorTextTest` (4), `JobFailureReporterTest` +1, `EnvExampleTest` +1 (страж ключей env). Честные оговорки — в `docs/PROGRESS.md`.

**Приёмка батча 6.4 (2026-11-25):** полный прогон в контейнере — **663 passed (3301 assertions)**, 0 падений (1291 с); PHPStan 0; `pint --test` — 567 файлов; фронтенд не менялся. Новые тесты: `ApiAuthHardeningTest` +2 (fail-closed без токена; `statefulApi()` не включён), `MediaConfigTest` +1 (приватный s3 без публичного `url`). Итог: **все волны 1–6 закрыты** (16 важных + 38 средних закрыты, 20 несрочных — закрыты или отложены с обоснованием).

**Найдено при исполнении Волны 3 (не из ревью):** сборка падала из-за `.dockerignore`, исключавшего каталоги `storage/framework/views` и `storage/logs` целиком (`realpath()` → пустой `view.compiled` → «Please provide a valid cache path») — закрывает Н22; `pecl install imagick redis` без версии упал на «No releases available» → расширения переведены на пиннутые исходники GitHub; два контура в одном каталоге конфликтовали по имени Compose-проекта → у prod-контура `name: larabooru-prod`; `DB_SSLMODE=require` несовместим со встроенным postgres → значение настраиваемое; `pkgconf-bin` — отдельный пакет, из-за чего purge не снимал `pkgconf`.

 `force="true"` в `phpunit.xml` пишет значения только в `putenv()` и `$_ENV`, а Laravel читает **`$_SERVER` первым** (phpdotenv: `ServerConstAdapter` → `EnvConstAdapter` → `PutenvAdapter`). Окружение контейнера (`APP_ENV=local`, redis-драйверы) попадает именно в `$_SERVER`, поэтому одного `force` было недостаточно — значения продублированы блоком `<server>` (см. `docs/PROGRESS.md`, раздел «Пост-ревью 2026-11-24»).

**Состояние кода:** Волны 1–6 закрыты целиком (последние кодовые коммиты — `586d812` 4.1, `5981646` 4.2a, `1e11772` 4.2b, `f7c6bd1` 5.1, `b761e67` 5.2, `a1e2abd` 6.1, `b1f24ea` 6.2, `7a1e7c1` 6.3, `e63e61b` 6.4), рабочее дерево чистое. До `8d7f857` ветка отправлена в `origin/main`; коммиты `a1e2abd`, `c7aced9`, `63139ca`, `b1f24ea`, `7a1e7c1`, `e63e61b` и docs-коммиты — push за владельцем. **Вне батча 6.1 найдено и исправлено:** лимит `time` в `policy.xml` (Волна 5) считался накопительно на процесс и фаталом убивал долгоживущие PHP-процессы (FPM/Horizon/`artisan test`) — лимит убран (`c7aced9`), dev-образ пересобран, полный прогон после фикса зелёный. **Вне ревью найдена и исправлена поломка входа:** `URL::forceRootUrl()` (фикс С3) зашивал `APP_URL` в JS-бандл Wayfinder, поэтому на prod-стенде (`:8001`) формы уходили на `:8000` и кнопка «Войти» не срабатывала; генерация Wayfinder теперь даёт относительные пути, прогон 614 passed.

---

## 1. Анализ замечаний: что подтвердилось, что уточнено

### 1.1. Итог проверки

| Результат | Кол-во | Комментарий |
|---|---|---|
| Подтверждено кодом | 63 | Защита в указанном месте действительно отсутствует/неполна |
| Подтверждено с уточнением формулировки | 8 | Суть верна, обоснование или масштаб — нет |
| Переоценено по серьёзности | 9 | Влияние ниже заявленного (латентно, недостижимо, только стафф) |
| **Недооценено по серьёзности** | **11** | Влияние выше заявленного — учтено в триаже (см. 1.3) |
| Полностью неверных | 0 | Ошибочных «фантомов» в отчёте нет |

Ключевой вывод: **отчёт добросовестный** — ни одного замечания, потерявшего основание. Но у 11 пунктов реальное влияние выше заявленного, а у 9 — ниже. Это меняет порядок работ относительно «топ-9» из отчёта.

### 1.2. Уточнения, которые нужно внести в отчёт (важно для приоритета)

| ID | Формулировка в отчёте | Что показал код |
|---|---|---|
| **Д4** | «алиас `not-banned` **не подключён ни к одному маршруту**» | Буквально верно про алиас, но **по смыслу неверно**: класс подключён к группе `web` (`bootstrap/app.php:53`), веб-баны работают (тест `tests/Feature/Auth/BannedUserTest.php`). Дыра — **только API**. Замечание остаётся, но «бан не действует в приложении» — неверно |
| **С11** | «нет ограничения сложности поиска» | В API лимиты **уже есть** (`app/Http/Requests/Api/SearchPostsRequest.php:32-34`: `tags max:20`, `query max:200`). Претензия — только к веб-поиску (`PostController.php:214-219`) и к отсутствию `statement_timeout` |
| **С5** | «нет лимитов … (`routes/api.php:113`)» | API-часть под групповым `throttle:api-authenticated` (300/мин). Верно только для веб-маршрутов DMail/заметок/форума/жалоб/`users/search` |
| **Н13** | «passkey-кода нет (0 вхождений)» | Бэкенд-каркас Passkeys **есть и намеренно выключен** (ADR-0012, `PasskeysDisabledTest`). Мёртвая — только npm-зависимость `@laravel/passkeys` |
| **С38** | «`pg_trgm` … требует superuser» | Для целевого **PG16 неверно**: `pg_trgm` — trusted extension, достаточно `CREATE` на БД. Остаётся гигиена «один источник истины» |
| **Н16** | «`platform` 8.4.27» | В `composer.json:122-125` пиннятся `ext-posix`/`ext-pcntl`, **не** версия PHP. `"php": "^8.3"` при образе 8.4 — подтверждено |
| **С40** | «`phpunit.xml` … `FORTIFY_EMAIL_VERIFICATION=true` вопреки ADR-0013» | В `phpunit.xml` это **осознанное документированное решение** (`docs/dev-phase-02.md:10,38`), ADR-0013 говорит про local/staging/prod. Замечание к `phpunit.xml` в этой части снимается |
| **С20** | «S3-диск: `visibility` не задан» | **Недостижимо сейчас**: `MediaStorage` жёстко забинджен на `LocalMediaStorage`, а `league/flysystem-aws-s3-v3` вообще не установлен — диск `s3` не инстанцируется |
| **С22** | «утечка ограничена стаффом» | Канал `admin.dashboard` — admin-only, фронт экранирует, письма идут админам. Реально Low |
| **С31** | «`max_execution_time=300` для транскодинга при `horizon.timeout=3600`» | Для CLI `max_execution_time` жёстко `0`. Реальный конфликт один: `memory_limit=1024M` == `memory` видео-супервизора (нет запаса) |
| **Н21/Н22/С34/С25** | соответственно «исполнение произвольного файла», «образ сломается», «нет deny для /horizon», «высокая из-за 1,29 ГБ» | Н21 — латентная гигиена (нет `fastcgi_split_path_info`, `PATH_INFO` пуст); Н22 — не дефект (Blade/Monolog сами создают каталоги); deny уже даёт Laravel-гейт (реальная проблема — С14); С25 — проблема в `-dev`-заголовках в слое, а не в размере |
| **С27** | «нет HEALTHCHECK ни в образе, ни у …» | У `postgres`/`redis`/`mailpit` healthcheck **есть** (`docker-compose.yml:171-175,186-190,205-210`), и `app`/`horizon`/`reverb` уже ждут `condition: service_healthy`. Без condition только `nginx` |
| **С21** | «58 JSON-снапшотов, 3.8 МБ» | Сейчас 61 файл / 2.79 МБ; `media-library` и `app/mail` пусты. Суть верна, цифры поправить |

### 1.3. Недооценённые замечания — поднимают приоритет

| ID | Почему выше заявленного |
|---|---|
| **С1** | За nginx `$request->ip()` = IP контейнера → **глобальными** становятся не только 60/мин api и 30/мин search, но и `login` 5/мин, `register`/`forgot-password` 3/час (`FortifyServiceProvider.php:88-92,103-104`). В целевом контуре это блокировка входа/регистрации **для всех сразу**. Рекомендация отчёта неполна: без проброса `HTTP_X_FORWARDED_FOR` в nginx один `trustProxies` не даёт эффекта |
| **Н4** | Новый аккаунт не получает роль `user` (25 прав) → **403 на голос/избранное/жалобу/комментарий** (`PostPolicy.php:57-70`, `CommentPolicy.php:21-24`). Это функциональная поломка основного сценария, а не «маскировка ошибок». В dev незаметно: сидер выдаёт тестовым пользователям `admin` (`DatabaseSeeder.php:31`) |
| **С9** | `pending`/`flagged` виден **гостю по прямой ссылке**, без auth: `PostPolicy::view()` смотрит только `deleted`/`private`, а веб-маршрут без auth. Обход пре-модерации и автофлага (API такие посты отдаёт 404 — веб слабее API) |
| **С10** | В **API** проверок нет вообще: `ability:posts.write` (есть у любого после логина) и **ни одного `Gate::authorize`** в `Api/V1/PostController.php:61-98` → обход и permission `posts.vote/flag`, и порога автоскрытия (`FlagPostAction.php:45`), плюс оракул `score` |
| **Н2** | `/media` без троттлинга + необработанный `PathTraversalDetected` = неаутентифицированный генератор 500-х с записью в Sentry (и стектрейсом при `APP_DEBUG=true`). Это уровень «С», а не «шум» |
| **С40, строка `.env.example:143`** | `MAIL_FILE_PATH=storage/app/mail, SENTRY_LARAVEL_DSN= (пусто)` — не «косметика»: phpdotenv v5.8 не принимает непустое значение с пробелами без кавычек (`EntryParser.php:287-294`, собственный тест библиотеки `testParseInvalidSpaces`) → `InvalidFileException` → `safeLoad()` её не глушит → Laravel `exit(1)` «The environment file is invalid!». А `.env` штатно копируется из `.env.example` в `composer setup` (`composer.json:56`), `README.md:47` и в CI (`tests.yml:93-96`), то есть **свежая установка и CI должны падать на `key:generate`**. Требует подтверждения одной командой (см. §5) |
| **Д8** | Не «нет контура», а **двойной блокер**: prod-образ ещё и не воспроизводим из чистого клона — фронтенд обязан быть собран на хосте заранее (`Dockerfile:81-84`, `public/build` в `.gitignore`), а `.env`/`APP_KEY` в образ не попадают по контракту вообще |
| **Н19** | Не «косметическое дублирование», а функциональный рассинхрон: у `horizon` нет `MAIL_MAILER`/`BROADCAST_CONNECTION`/`SESSION_DRIVER` → письма из очереди и из web уходят разными транспортами |
| **С36** | Следствие сильнее заявленного: при `MAIL_MAILER: log` тела писем, **включая ссылки сброса пароля**, пишутся в `storage/logs/laravel.log` |
| **Н9** | Подано как «осознанное решение ADR-0006», но цена исправления почти нулевая (`strip => true` сохраняет ICC/hdrgm), а проблема шире: конверсии MediaLibrary не читают `intervention-image.php` и не стрипают вообще |
| **Д9** | Помимо CSRF механизм массовых падений — `prevent_lazy_loading` из `APP_ENV=local` (`config/performance.php:11` + `AppServiceProvider.php:175`): N+1 в тестах валит исключением. И тот же дефект `force` ломает CI-таргетинг БД (`.github/workflows/tests.yml:63,98-101` — `createdb moobooru_develop_test` мёртв) |
| **С24/С26** | С24: `pecl install imagick` без версии меняет набор делегатов (AVIF/HEIC) **между сборками одного коммита** — прод может «потерять» формат без изменения кода. С26: root + bind-mount `.env` означает, что любой плагин/RCE читает `APP_KEY` и пароль БД, плюс это документированная причина 404 на медиа (`README.md:120-121`) |

### 1.4. Ложные связки, которых нужно избегать

- **Д4 ≠ «баны не работают»** — веб защищён; не надо трогать web-middleware.
- **Д2 ≠ «активный XSS»** — в `resources/js` ровно **2** вхождения `{@html}`, оба в `PaginationLinks.svelte` (метки пагинатора Laravel), тела комментариев/DMail/форума рендерятся экранированно. Правильная формулировка — **латентный stored XSS** + payload доступен анонимно в JSON API (`CommentResource`, `DmailResource`).
- **Д3 ≠ «приватные посты читаются через API»** — `GET /api/v1/posts/{ulid}` защищён (`Api/V1/PostController.php:56`); утекают **под-ресурсы, пулы и состав пула**.
- **С8** — не уязвимость, а **ложное чувство закрытого API** (defense-in-depth).
- **Д1, вектор 3** — имена файлов UUIDv4, перебором не берутся; это «публично доступный мусор», а не массовая утечка. Главные векторы — soft-delete и `status = deleted`.

---

## 2. Триаж: важные / средние / несрочные

Критерии: **важное** — эксплуатируемая утечка/обход защиты, поломка основного сценария или блокер цели «развернуть в Docker»; **среднее** — реальный риск при определённых условиях, ресурсные/DoS-риски, воспроизводимость релиза; **несрочное** — гигиена, документация, DX, латентные и сегодня недостижимые пути.

### 2.1. Важные (16) — до развёртывания, в первую очередь

| ID | Суть | Волна |
|---|---|---|
| **Д1** | `/media/{path}` отдаёт файл публично, если путь не резолвится в пост; `public, max-age=31536000, immutable` | 1.1 |
| **Д3** | API v1: под-ресурсы приватного поста и приватные пулы без проверки видимости (IDOR) | 1.6 |
| **Д4** | API: бан, 2FA и подтверждение e-mail не действуют; ability `admin` выдаётся по паролю | 1.5 |
| **С4** | API-логин: 60/мин по IP вместо 5/мин по `email\|ip` | 1.5 |
| **С6** | Sanctum: токены бессрочны и не отзываются при бане/смене/сбросе пароля | 1.5 |
| **Д5** | Загрузка через API без валидации файла; расширение и обработчик — от клиента | 1.7 |
| **С9** | `pending`/`flagged` посты видны гостю по прямой ссылке | 1.2 |
| **С10** | `vote`/`favorite`/`flag` не проверяют `view`; в API — вообще нет политик/permissions | 1.2 + 1.6 |
| **Н4** | Регистрация не выдаёт роль `user` → 403 на голос/избранное/жалобу/комментарий | 1.3 |
| **Д2** | `HtmlSanitizer` обходится `<svg/onload=…>`, `<img/src=…>` (латентный stored XSS + анонимная выдача в API) | 1.4 |
| **Д6** | Пустой `SESSION_SECURE_COOKIE=` в `.env.example` отключает Secure-куки в prod | 2.2 |
| **Д9** | `make test` идёт с `APP_ENV=local` и очищает dev-БД; CI тоже таргетит `moobooru_develop` | 2.1 |
| **С40** | `.env.example:143` — фатальная для phpdotenv строка: свежая установка и CI падают | 2.2 |
| **Д7** | Dev-стек публикует БД/Redis/Mailpit/Reverb/Vite наружу, Redis без пароля, `POSTGRES_PASSWORD: secret` | 3.2 |
| **С1** | Нет `trustProxies` (+ нет XFF в nginx) → лимиты login 5/мин и register 3/час становятся глобальными | 3.3 |
| **Д8** | Нет production-контура развёртывания; prod-образ не воспроизводим из чистого клона | 3.1 |

### 2.2. Средние (38) — ближайшие спринты, после важных

**Доступ, лимиты, API-гигиена (11):** С2 (IP-баны не применяются), С3 (`Host` не валидируется → отравление ссылок сброса), С5 (нет лимитов на DMail/заметки/форум/жалобы/`users.search` в вебе), С7 (`/health` раскрывает исключения БД/Redis и размер очереди), С8 (`API_PUBLIC_READ=false` не закрывает чтение), С11 (веб-поиск: число тегов не ограничено, нет `statement_timeout`), С12 (Reverb: `allowed_origins => ['*']`, лимиты выключены), С14 (Horizon открыт гостю в `local`), Н5 (парольная политика только в `production`), Н15 (`author.id` и тело в публичных broadcast-каналах против контракта), С23 (расширение/`file_ext` от клиента).

**Медиа и очереди (9):** С16 (Imagick без `setResourceLimit`/`policy.xml`, декодирование в HTTP), С17 (до 60 полных декодирований на кадр), С18 (видео без лимитов длительности/разрешения, `timeout=3600`, `tries=3`, превью в полном разрешении), С19 (`Content-Disposition`/белый список MIME; `private` → `no-store, public`), С32 (`retry_after=90` при `timeout=3600`), Н2 (500 вместо 404 на `/media`, нет троттлинга), Н8 (`RegeneratePreviewsJob`: удаляет до перегенерации, нет `failed()`, видео как изображение, не диспатчится), Н9 (`strip => false` — EXIF/GPS в производных), С21 (`.dockerignore` тащит dev-данные в prod-слой).

**Инфраструктура, релиз, hardening (18):** С24 (нет пиннинга образов/PECL/Node), С25 (`-dev`-тулчейн в prod-слое), С26 (root + bind-mount `.env`), С27 (нет healthcheck у `app`/`nginx`/`horizon`/`reverb`; `nginx` без `condition`), С28 (нет лимитов ресурсов и ротации логов), С29 (лимиты nginx/PHP не согласованы), С30 (нет активного `php.ini`: `display_errors`/`log_errors`/`cgi.fix_pathinfo`/`max_input_vars`), С31 (один `app.ini` для FPM и CLI: `memory_limit` без запаса), С33 (`package:discover` неявный), С34 (nginx: `server_tokens`, кэш статики, `deny`), С35 (README «быстрый старт» невыполним), С36 (`MAIL_MAILER: log` перебивает `.env` — письма в лог), С38 (дубль `CREATE EXTENSION pg_trgm`), С39 (CI job `docker` без SHA-пиннинга/сканов/smoke), Н17 (Dependabot без docker-экосистемы), Н18 (нет `config/route/view:cache`, `validate_timestamps=0` без процедуры сброса), Н19 (дубли `environment` в compose разошлись), Н21 (nginx `location ~ \.php$` без `try_files =404`).

### 2.3. Несрочные (20) — гигиена, документация, латентное

| ID | Суть |
|---|---|
| Н1 | LIKE-шаблоны: `%`/`_` не вырезаются в API-поиске художников (эталоны в вебе есть) |
| Н3 | API форума пишет `user_id` вместо `creator_id` → автор ответа теряется (`creator_id = null`) |
| Н6 | Комментарий в `EnsureApiAbility` противоречит коду Sanctum (провоцирует опасное «исправление») |
| Н7 | Латентный обход `ability:*` при включении `statefulApi()` (сейчас не включён) |
| Н10 | Cookie `sidebar_state`/`appearance`/`color_scheme` без `SameSite`/`Secure`, без серверной валидации значения |
| Н11 | `{@html link.label}` — единственный raw-HTML-сток на фронте (сегодня безопасен) |
| Н12 | `tsconfig.json`: `strict` перекрыт `noImplicitAny: false`; линтер исключает `resources/js/components/ui/*` |
| Н13 | `@laravel/passkeys` в `package.json` — мёртвая npm-зависимость (бэкенд-каркас намеренный) |
| Н14 | `UserPicker`: `fetch` без проверки `response.ok` → необработанный reject на 419/500 |
| Н16 | `composer.json`: `"php": "^8.3"` при целевом 8.4; инертный `php-http/discovery` в `allow-plugins` |
| Н20 | Монтирование `./storage/app/media` в тот же путь — no-op |
| Н22 | `.dockerignore` исключает каталоги `storage/framework/views` и `storage/logs` (по сути не дефект) |
| Н23 | Расхождения `.env` ↔ `.env.example` ↔ ТЗ (драйверы, таймзоны, отсутствующие `*_*`-переменные) |
| Н24 | `phpunit.xml` не фиксирует `APP_KEY` и креды БД (тесты под ключом разработчика) |
| Н25 | `Makefile` target `npm-dev` поднимает второй Vite |
| С13 | Нет своего `config/cors.php` (действует wildcard-конфиг фреймворка) |
| С15 | `session_hash` без соли; внешний скрипт аналитики без SRI |
| С20 | S3-диск: `visibility` и `url()` в обход — **недостижимо сейчас** (диск не установлен/не забинжен) |
| С22 | Тексты ошибок job (абсолютные пути) хранятся и рассылаются — только стаффу |
| С37 | `VITE_USE_POLLING=true` из README не читается нигде |

---

## 3. План устранения по приоритетам

Правила выполнения (по `AGENTS.md` проекта): **один батч — один коммит**; перед правками — показать план по файлам; после — прогнать `php artisan test`, `phpstan` level 7, `pint --test`, `svelte-check`, `npm run build`, `app:check-translations`; изменения событий/props — вместе с `docs/` и тестом; при смене решений — ADR.

Объём: **S** — 1 файл до ~30 строк; **M** — 2–4 файла + тесты или новая логика; **L** — новый контур/несколько слоёв.

### Волна 1 — «Немедленно: закрыть утечки и поломки» (важное; ≈3–4 вечера)

Порядок внутри волны — по убыванию «утечка × дешевизна фикса».

#### Батч 1.1 — Медиа-эндпоинт (Д1 + попутно Н2, С19) · M
- **Файлы:** `app/Http/Controllers/MediaController.php`, `app/Services/Media/LocalMediaStorage.php`, `routes/web.php`, `app/Services/Media/MediaPathGenerator.php`.
- **Суть:** нормализовать путь **один раз** и использовать одну и ту же строку для `exists()`, запроса в БД и `absolutePath()`; искать владельца через `withTrashed()`; отдавать **404**, если владельца нет; отклонять `deleted_at` и `status = deleted` (важно: модерация ставит `status = deleted` **без** soft-delete — `ResolveFlagAction.php:41`); `try/catch` на `PathTraversalDetected`/`CorruptedPathDetected` → 404 вместо 500; `Content-Disposition: attachment` для MIME вне белого списка; не допускать дефолтного `setPublic()`; троттлинг на `/media`; `tmp/` — на непубличный диск + `scheduled`-очистка.
- **Приёмка:** тесты: гость на файл мягко удалённого поста → 404; `status = deleted` → 404; `avatars/./file`, `avatars/nosuchdir/../file` → 404 (не 200); `../` → 404 (не 500); приватный пост без прав → 404/403; файл без владельца → 404. Проверить, что заголовок больше не `public, immutable` для непубличных ветвей.
- **Риск:** `view()`-семантика 404 против 403 для `private` — открытый вопрос из `docs/ai-phase-07.md`; зафиксировать решение ADR-0020.

#### Батч 1.2 — Политики видимости (С9 + С10 веб) · S
- **Файлы:** `app/Policies/PostPolicy.php`, `app/Policies/NotePolicy.php`, при необходимости `app/Http/Controllers/NoteController.php`.
- **Суть:** в `view()` — `status !== STATUS_ACTIVE` доступен только стаффу; в `vote`/`favorite`/`flag` — ранний `if (! $this->view($user, $post)) return false;`; в `NotePolicy::view()` учитывать видимость **родительского поста** (сейчас смотрит только `is_active` — веб-история заметок приватного поста отдаётся по прямой ссылке).
- **Приёмка:** гость → 404/403 на `pending` и `flagged`; автор приватного поста видит свой; стафф видит всё; голос/избранное/жалоба на невидимый пост → 403.
- **Риск:** правка `view()` затрагивает листинги и страницы — прогнать `tests/Feature/Pages/*` и модерацию.

#### Батч 1.3 — Регистрация (Н4) · S
- **Файлы:** `app/Actions/Fortify/CreateNewUser.php`.
- **Суть:** `$user->assignRole('user')` при создании (роль `user` = 25 прав из `RoleAndPermissionSeeder.php:39-49`).
- **Приёмка:** новый аккаунт проходит голос/избранное/жалобу/комментарий; тест на матрицу прав новичка.
- **Примечание:** локально баг не виден — сидер выдаёт тестовым пользователям `admin`; тест должен создавать обычного пользователя.

#### Батч 1.4 — Санитайзер (Д2) · S (+тесты)
- **Файлы:** `app/Support/Html/HtmlSanitizer.php`, `tests/Feature/Security/HtmlSanitizerTest.php`.
- **Суть:** убрать ранний выход, заменив на проверку `<` + буква (`preg_match('#<[a-z]#i', …) !== 1`), либо всегда прогонять DOM-путь; добавить тесты-обходы `<svg/onload=…>`, `<img/src=…>`, `<a href="//evil">`, плюс проверку, что plain text `Рыба & мясо < 3` не портится.
- **Приёмка:** 3 строки + 3–4 теста; проверить сохранение легитимных текстов со сравнениями (`<`, `>`).

#### Батч 1.5 — Аутентификация API (Д4 + С4 + С6) · M
- **Файлы:** `bootstrap/app.php`, `app/Http/Middleware/EnsureUserIsNotBanned.php` (сделать JSON-совместимым: сейчас делает redirect), `app/Http/Controllers/Api/V1/AuthController.php`, `app/Actions/Moderation/BanUserAction.php`, `app/Providers/AppServiceProvider.php` (лимитер), `config/sanctum.php`, `app/Http/Controllers/Settings/SecurityController.php`, `app/Actions/Fortify/ResetUserPassword.php`, `routes/api.php`, `.env.example`.
- **Суть:** подключить `EnsureUserIsNotBanned` к группе `api`; в `login` проверять активный бан, `hasVerifiedEmail()` и второй фактор; **не выдавать ability `admin` без 2FA**; `$user->tokens()->delete()` при бане, смене и сбросе пароля; `SANCTUM_EXPIRATION` (вместо `null`) и `SANCTUM_TOKEN_PREFIX`; лимитер `api-login` с ключом `email|ip`, 5/мин; маршрут `DELETE /api/v1/auth/tokens/{id}`.
- **Приёмка:** тесты: забаненный с валидным токеном → 403 и не может выпустить новый; неверифицированный → 403; стафф с включённой 2FA → 403/требование 2FA; после смены/сброса пароля старые токены → 401; 6-я попытка логина → 429.
- **Зависимость:** от С1 (без `trustProxies` ключ `email|ip` считает IP прокси) — но батч самодостаточен.
- **Решение владельца:** обязателен ли 2FA для стаффа в API (иначе ability `admin` для API нужно просто запретить).

#### Батч 1.6 — Видимость и публичность API (Д3 + С8 + С10-API) · M
- **Файлы:** `routes/api.php`, `app/Http/Controllers/Api/V1/{Comment,Note,Pool,Post}Controller.php`, новый middleware (`EnsureApiReadAccess`) в `app/Http/Middleware/`.
- **Суть:** `Gate::authorize('view', $post|$pool)` в под-ресурсах (комментарии, заметки, история версий), `throttle` + `auth:sanctum` там, где сейчас только `throttle:api`; в `PoolController::index` повторить фильтр `is_public` веб-версии, в `show` — фильтровать состав пула по видимости; фильтровать `is_spam` по роли; `Gate::authorize('vote'|'favorite'|'flag', $post)` в `Api/V1/PostController.php:61-98`; решение `config('api.public_read')` вынести в один middleware на группу чтения.
- **Приёмка:** гость: `/api/v1/pools` без приватных, `/api/v1/pools/{ulid}` приватного → 404/403, комментарии/заметки/версии приватного и `pending` поста → 404/403; `API_PUBLIC_READ=false` закрывает **все** read-маршруты; токен с `posts.write` без `posts.vote` → 403 на vote.
- **Риск:** реорганизация `routes/api.php` — держать правило «статические маршруты раньше динамических» (урок 2026-11-22).

#### Батч 1.7 — Загрузка через API (Д5 + С23) · M
- **Файлы:** `app/Http/Controllers/Api/V1/PostController.php`, `app/Http/Requests/StorePostRequest.php` (переиспользовать), `app/Actions/Posts/CreatePostAction.php`, `app/Services/ImageProcessing/ImageService.php`, `app/Http/Controllers/PostController.php`.
- **Суть:** те же правила, что в вебе (`max:`, `mimes:`, `ImageFileRule`/`VideoFileRule`); расширение выводить из **определённого MIME** (`guessExtension()`/карта MIME→ext) и использовать его для выбора job'а, имени temp-файла и `posts.file_ext`.
- **Приёмка:** API-загрузка `.svg`/`.html`/файла > лимита → 422; MP4 с именем `.jpg` → уходит в видео-обработчик.
- **Проверка гипотезы:** цепочка «SVG → inline XSS» ослаблена CSP `script-src 'self'` + `nosniff`; проверять на стенде не обязательно, но `Content-Disposition` (батч 1.1) закрывает её окончательно.

### Волна 2 — «Чтобы проверки не врали» (важное: Д9, С40 + env-контур; ≈1 вечер)

#### Батч 2.1 — Тестовое окружение (Д9 + Н24 + CI) · S
- **Файлы:** `phpunit.xml`, `docker-compose.yml`, `Makefile`, `README.md`, `.github/workflows/tests.yml`.
- **Суть:** `<env … force="true"/>` для `APP_ENV`, `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD` (заодно Н24: фиксированный тестовый `APP_KEY`); убрать хардкод `APP_ENV: local`/`DB_DATABASE: moobooru_develop` из `app`/`horizon`/`reverb` (брать из `.env`); в `make test` — явные `-e APP_ENV=testing -e DB_DATABASE=moobooru_develop_test`; починить мёртвый `createdb` в CI; предупреждение в README.
- **Приёмка:** `docker compose exec app php artisan env` даёт `testing`; `make test` **не** трогает `moobooru_develop` (маркерный эксперимент из отчёта повторить); тесты идут с `prevent_lazy_loading`, как в CI; полный прогон зелёный.
- **Примечание:** после фикса ожидаемо «покраснеют» тесты, которые раньше проходили в `local` — это и есть цель.

#### Батч 2.2 — Env-контур и документы (С40 + Д6 + С35, попутно С36, Н19, Н23, С37) · M
- **Файлы:** `.env.example`, `config/session.php`, `docker-compose.yml`, `README.md`, `config/queue.php`.
- **Суть:** `#` перед строкой `143` (проверить командой из §5); убрать `SESSION_SECURE_COOKIE=` (или `filter_var(env('SESSION_SECURE_COOKIE', app()->isProduction()), FILTER_VALIDATE_BOOL)`); `APP_DEBUG=false`/`FORTIFY_EMAIL_VERIFICATION=false`/`LOG_LEVEL=warning` в локальных значениях + отдельный prod-пример; `sslmode=require` для prod; единый `x-app-env`-якорь вместо трёх разошедшихся блоков (закрывает С36 и Н19); README: `cp .env.example .env` + `key:generate` первым шагом, заглушки `REVERB_*`, инструкция сборки prod-образа; убрать или реализовать `VITE_USE_POLLING`.
- **Приёмка:** на чистом клоне «быстрый старт» из README проходит; Mailpit получает письма; письма сброса пароля не в `laravel.log`.

### Волна 3 — «Развёртывание в Docker» (важное: Д7, Д8, С1; ≈3–4 вечера)

#### Батч 3.1 — Prod-контур (Д8 + С27 + С33 + Н18) · L
- **Файлы:** `docker-compose.prod.yml` (новый), `docker/php/entrypoint.sh` (новый), `Dockerfile`, `docs/deploy.md`, `docs/dev-phase-12.md`.
- **Суть:** образ из GHCR по digest, без bind-mount, том медиа, `secrets`, healthcheck, без публикации внутренних портов; entrypoint: ожидание БД → `migrate --force` → `storage:link` → `optimize` (+ `view:cache`) → `exec php-fpm`; `CMD`/`ENTRYPOINT` в prod-стадии; явный `package:discover`; описано, откуда берутся `.env`/`APP_KEY`; убрать/реализовать заявленную стадию `assets`; решить вопрос `public/build` (сейчас образ невоспроизводим из чистого клона без `npm run build` на хосте).
- **Приёмка:** `docker compose -f docker-compose.prod.yml up -d` на чистом клоне → приложение отвечает, миграции применены, кэши собраны; healthcheck у `app`/`nginx`/`horizon`/`reverb`; `nginx` ждёт `service_healthy`.
- **Зависимость:** ADR-0015 (хостинг) — без решения владельца батч можно сделать «в общем виде», но SSL/бэкапы/алерты (пункты Фазы 12) останутся.

#### Батч 3.2 — Hardening dev-стека (Д7 + С28 + Н19/Н20 + С26) · M
- **Файлы:** `docker-compose.yml`, `docker/postgres/init/*`, `.env.example`.
- **Суть:** привязка портов к loopback (`127.0.0.1:6379:6379` и т.д.); `redis-server --requirepass ${REDIS_PASSWORD:?}`; `POSTGRES_PASSWORD: ${DB_PASSWORD:?}`; убрать `MP_SMTP_AUTH_ACCEPT_ANY/ALLOW_INSECURE`; не публиковать `8080`; `REVERB_*` — на окружение; `user: "${UID:-1000}:${GID:-1000}"` + монтировать только нужное; блок `x-logging` (max-size/max-file) и лимиты ресурсов; удалить no-op монт медиа.
- **Приёмка:** `docker compose ps` — ни одного `0.0.0.0` наружу; `redis-cli ping` без пароля → ошибка аутентификации.

#### Батч 3.3 — Прокси, хосты, nginx, PHP (С1 + С3 + С29 + С30 + С31 + С34 + Н21) · M
- **Файлы:** `bootstrap/app.php`, `docker/nginx/default.conf`, `docker/php/conf.d/app.ini`, `docker/php/conf.d/opcache.ini`, новый `docker/php/conf.d/cli.ini`, `Dockerfile`.
- **Суть:** `$middleware->trustProxies(at: '*')` **и** `fastcgi_param HTTP_X_FORWARDED_FOR $proxy_add_x_forwarded_for` + `HTTP_X_FORWARDED_PROTO $scheme` в nginx (иначе фикс не работает); `$middleware->trustHosts()` + `URL::forceRootUrl(config('app.url'))`; `client_max_body_size` с запасом на multipart, `fastcgi_read_timeout` > `max_execution_time`, задать `client_body_timeout`/`fastcgi_send_timeout`; активные `display_errors=Off`, `log_errors=On`, `error_log=/proc/self/fd/2`, `allow_url_fopen=Off`, `cgi.fix_pathinfo=0`, `max_input_vars=3000`; отдельный `cli.ini` с запасом `memory_limit` (видео-супервизор = 1024 МБ); `server_tokens off`, кэш статики, `try_files $uri =404` для `.php`.
- **Приёмка:** `$request->ip()` за nginx = реальный IP клиента; `php -i` в FPM показывает заданные значения; лимиты login/register перестают быть глобальными (тест: два разных IP — разные счётчики).

#### Батч 3.4 — Пиннинг и CI (С24 + С39 + Н17 + С25 + С21) · M
- **Файлы:** `Dockerfile`, `docker-compose.yml`, `.github/workflows/tests.yml`, `.github/dependabot.yml`, `.dockerignore`.
- **Суть:** digest-пиннинг базовых/сервисных образов и версий PECL (`imagick-x.y.z`, `redis-z.y.z`), Node через `COPY --from=node:22-bookworm-slim` вместо `curl|bash`; стадия `builder` + `runtime` (убрать `-dev`-пакеты и `pkg-config`/`git`); SHA-пиннинг трёх docker-actions, SBOM + сканирование + smoke-тест, тег только `sha-<sha>`; `package-ecosystem: docker` и `docker-compose` в Dependabot; четыре строки в `.dockerignore` (`storage/inertia-devtools`, `storage/media-library`, `storage/app/mail`, `storage/framework/cache/locks`).
- **Приёмка:** две сборки одного коммита дают одинаковый `php -m`; `docker history` prod-образа не содержит `-dev`-пакетов; в образе нет `storage/inertia-devtools`.

### Волна 4 — Средние: доступ и лимиты (≈1–2 вечера)

#### Батч 4.1 — Модерация, лимиты, разведка (С2, С5, С7, С8-остаток) · M
- **Файлы:** новый `app/Http/Middleware/EnsureIpIsNotBanned.php`, `bootstrap/app.php`, `routes/web.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/HealthController.php`.
- **Суть:** middleware проверки `ip_bans` по `ip_addr` + `expires_at` (web+api) — иначе IP-баны декоративны; лимитеры на DMail, заметки, ответы форума, заявки алиасов/импликаций, жалобы, `users/search`; `/health` возвращает только `ok/fail`, детали — в лог (сейчас отдаёт `$e->getMessage()`, размер очереди и запас диска анонимно).
- **Приёмка:** забаненный IP → 403; 429 на каждом новом лимитере; `/health` не содержит текстов исключений и `queue_size`.

#### Батч 4.2 — Reverb, Horizon, поиск, пароли (С11, С12, С14, Н5, Н15) · M
- **Файлы:** `config/reverb.php`, `config/cors.php` (новый, попутно С13), `app/Providers/HorizonServiceProvider.php`, `app/Http/Controllers/PostController.php`, `app/Support/Postgres/TsQuery.php`, `config/database.php`, `app/Providers/AppServiceProvider.php`, `app/Events/{CommentPosted,ForumReplyPosted}.php`, `resources/js/types/events.ts`, раздел 6 ТЗ.
- **Суть:** конкретные `allowed_origins` через env, `REVERB_APP_RATE_LIMITING_ENABLED=true`, `max_connections`; убрать привязку гейта Horizon к `app()->environment('local')` (подтверждено: гость получает 200); ограничить число тегов/термов в веб-поиске как в API + `statement_timeout`; парольная политика для `production`**+`staging`**; в события отдавать `author.ulid`/`handle` вместо внутреннего `id` (и синхронизировать `types/events.ts` + ТЗ + тест).
- **Приёмка:** `/horizon` гостю → 403; чужой Origin не подключается к WS; 201 тег в веб-поиске → 422; в публичном канале нет внутренних `user.id`.

### Волна 5 — Средние: медиа и очереди (≈2 вечера)

#### Батч 5.1 — Ресурсы обработки изображений (С16, С17, Н9) · M
- **Файлы:** `config/intervention-image.php`, `app/Rules/ImageFileRule.php`, `app/Services/ImageProcessing/ImageService.php`, `Dockerfile` (+ `docker/php/conf.d/` — `policy.xml` если не хватает дистрибутивного), `docs/adr/0006-media-stack-imagick-ffmpeg.md`.
- **Суть:** `Imagick::setResourceLimit` (memory/map/area/width/height) + осознанный `policy.xml` (проверить, что кладёт Debian-пакет); глубокое декодирование унести из FormRequest в job; `extractFrames()` — одно `decodePath` на файл, кадры из того же core, `maxFrames` из конфига; `strip => true` (ICC/hdrgm сохраняются) + strip на конверсиях MediaLibrary.
- **Приёмка:** «бомба» 50 МБ не валит воркер (ошибка валидации/джоба); анимация декодируется один раз (счётчик вызовов в тесте); в производных нет EXIF/GPS.

#### Батч 5.2 — Очереди и видео (С18, С32, Н8, С38) · M
- **Файлы:** `app/Services/ImageProcessing/VideoService.php`, `config/laravel-ffmpeg.php`, `app/Jobs/ProcessUploadedVideoJob.php`, `config/horizon.php`, `config/queue.php`, `.env.example`, `app/Jobs/RegeneratePreviewsJob.php`, `docker/postgres/init/01-extensions.sql`.
- **Суть:** лимиты длительности/разрешения через ffprobe до обработки, разумный `timeout`/`tries`, масштабирование кадра-обложки; `REDIS_QUEUE_RETRY_AFTER` > `horizon.timeout`; `RegeneratePreviewsJob`: сначала перегенерировать, потом подменять в транзакции, добавить `failed()`, ветку по видео, `finally` для temp; `pg_trgm` — один источник (миграция).
- **Приёмка:** видео сверх лимита → 422 без запуска ffmpeg; `retry_after > timeout` подтверждён тестом конфигов; отмена/падение `RegeneratePreviewsJob` не теряет `post_files`.

### Волна 6 — Несрочные (по мере сил, батчами по темам)

| Батч | Состав | Объём |
|---|---|---|
| **6.1 Фронтенд-гигиена — ✅ закрыт 2026-11-25** (`a1e2abd`) | Н11 (`{@html}` → текст), Н12 (`noImplicitAny`, линт `ui/*`), Н14 (`response.ok`), Н10 (cookie), С15 (SRI + HMAC для `session_hash`) | S–M |
| **6.2 Мелкие дефекты — ✅ закрыт 2026-11-25** (`b1f24ea`) | Н1 (`%`/`_` в API-поиске), Н3 (`creator_id`), Н5 (см. 4.2), Н6 (комментарий), Н16 (`^8.4`, `allow-plugins`), Н25 (Makefile), Н20 (no-op монт) | S |
| **6.3 Документация и зависимости — ✅ закрыт 2026-11-25** (`7a1e7c1`) | Н23 (`.env` ↔ `.env.example` ↔ ТЗ + страж-тест ключей), Н13 (убран мёртвый `@laravel/passkeys` из npm; `npm audit` 12 high → 0), С37, Н22, С22 (маскировка путей в ошибках job) + `web-auth/webauthn-lib` 5.3.17 | S |
| **6.4 Латентное / по решению — ✅ закрыт 2026-11-25** (`e63e61b`) | Н7 (fail-closed abilities + страж `statefulApi()`), Н8 (см. 5.2), С13 (CORS-конфиг), С20 (S3 — заготовка приватная + подписанные ссылки), С24-остаток и Н18-остаток (preload/JIT) — отложены решением | S–M |

---

## 4. Что требует решения владельца (до или внутри соответствующих батчей)

| # | Решение | Влияет на | Почему нельзя решить в коде |
|---|---|---|---|
| 1 | Хостинг prod (ADR-0015): где разворачиваем, нужен ли managed PG/Redis, TLS | Д8, С24, С30, Фаза 12 (SSL, бэкапы, алерты) | Блокирует наполнение prod-контура деталями |
| 2 | `private`/`pending` пост: **404 или 403** для чужого/гостя | Батч 1.1, 1.2, ADR-0020 | Открытый вопрос из `docs/ai-phase-07.md`; влияет на тесты и UX |
| 3 | Обязателен ли 2FA для стаффа в API, или ability `admin` через API запрещаем вовсе | Батч 1.5, ADR-0013 | Политика безопасности, не техника |
| 4 | Лимиты медиа для **API** (совпадают ли с вебом: `max:`, число постов/час) | Батч 1.7, ADR-0014 | Должно быть согласовано с ТЗ |
| 5 | `strip` EXIF (ADR-0006): меняем на `true`? | Батч 5.1 | Продуктовый компромисс (приватность автора против сохранения метаданных) |
| 6 | Внутренний `user.id` в публичных broadcast-каналах: чинить события или контракт | Батч 4.2, ADR-0021 + раздел 6 ТЗ | Правка контракта = правка ТЗ + `types/events.ts` + тест |
| 7 | Политика `policy.xml`/лимитов Imagick и `statement_timeout` (значения) | Батчи 5.1, 4.2 | Зависит от целевого железа |
| 8 | Хранение `tmp/` — приватный диск + срок очистки (сколько держать) | Батч 1.1, ADR-0005/0019 | Операционное решение |
| 9 | Стадия `assets` в Dockerfile: реализовать или убрать из доков | Батч 3.1, `docs/dev-phase-01.md` | Расхождение кода и документации |

---

## 5. Что нужно подтвердить на живом стенде (нельзя решить чтением)

1. **С40/строка 143** — одна команда решает вопрос: `cp .env.example .env && php artisan --version` (ожидание: `The environment file is invalid!` / ненулевой код). Если подтвердится — это блокер свежей установки и CI.
2. **С16** — что реально лежит в `/etc/ImageMagick-*/policy.xml` собранного образа (Debian-пакет может давать дефолтные лимиты → «класс ImageTragick» окажется завышенным).
3. **С30** — `display_errors` именно в **FPM** (в отчёте значение снято из CLI-контекста; в FPM поведение иное — Laravel гасит на рантайме).
4. **Д9** — маркерный эксперимент повторить **после** батча 2.1 (доказать, что dev-БД больше не очищается).
5. **Векторы Д1** — приватный и удалённый пост на живом стенде (БД была пуста; механика подтверждена кодом и нормализацией путей).
6. **Фаза 11** — E2E/нагрузка (5 пунктов, открыты отдельно от ревью).

---

## 6. Порядок и регламент

1. **Волна 1 → 2 → 3** — строго по порядку: волна 1 закрывает утечки, волна 2 делает проверки достоверными (без неё нельзя утверждать, что волна 3 «работает»), волна 3 — развёртывание.
2. **Батч = один коммит** с сообщением вида `Post-review 1.1: медиа-эндпоинт — владелец поста, нормализация пути, 404` и отметкой в `docs/PROGRESS.md` (файл уже правился — добавить раздел «Пост-ревью»).
3. **Перед батчем** — показать человеку список файлов и суть правок (правило `AGENTS.md`).
4. **После каждого батча** — `php artisan test`, `phpstan` level 7, `pint --test`, `svelte-check`, `npm run build`, `app:check-translations`; для волны 3 дополнительно `docker compose config` и смоук на стенде.
5. **Новые тесты обязательны** для важных батчей (по образцу `tests/Feature/Security/*`, `tests/Feature/Api/*`), включая негативные кейсы (гость, чужая роль, приватный/удалённый объект).
6. **Правки решений — через ADR**: ADR-0020 (видимость), ADR-0013 (2FA/API), ADR-0014 (лимиты загрузки), ADR-0006 (strip), ADR-0021 + раздел 6 ТЗ (payload событий), ADR-0015 (хостинг).
7. **Вернуться к отчёту** после волны 3 и перепроверить 5 замечаний из §5 живым прогоном (команды уже выписаны в разделе 8 отчёта).

**Ожидаемая стоимость:** волна 1 ≈ 3–4 вечера, волна 2 ≈ 1, волна 3 ≈ 3–4, волны 4–5 ≈ 3–4, волна 6 — по мере сил. До развёртывания обязательны волны 1–3 (16 важных замечаний).

---

## 7. Осознанно отложено (не делать сейчас)

- **С20 (S3)** — путь недостижим: диск не установлен и не забинжен. **В 6.4 заготовка подготовлена:** диск объявлен `private`, публичный `url` убран из конфига, `S3MediaStorage::url()` отдаёт подписанную ссылку на 60 минут; реальная реализация и подключение — при первом использовании S3.
- **С22, С13, С15, Н13, Н22** — влияние ниже заявленного (стафф/латентно/не дефект); **закрыты попутно:** `С13` — 4.2b, `Н22` — 3.1, `Н13`, `С15`, `С22` — 6.1–6.3.
- **Н18 (preload/JIT, `opcache.preload`)** — оптимизация, не риск; базовое `optimize` входит в батч 3.1. **Остаток сознательно отложен в 6.4** (эффект зависит от целевого железа).
- **С25 (сокращение размера образа)** — как «похудение» не приоритет; в батче 3.4 сделано ради удаления `-dev`-поверхности. **Остаток (полное разделение builder/runtime) сознательно отложен в 6.4:** снимает транзитивные `-dev`-пакеты, но требует пересборки и проверки делегатов Imagick; риск выше выгоды.
- **Косметика форматирования `resources/js/components/ui/*`** — линт для них вернуть (Н12), но массовый рефакторинг примитивов не начинать.

---

## 8. Приложение: полная карта замечаний

| ID | Кратко | Приоритет | Батч | Объём | Поправка проверки |
|---|---|---|---|---|---|
| Д1 | media отдаётся публично, если владелец не найден; годовой публичный кэш | важное | 1.1 | M | +2-й вектор: `status = deleted` без soft-delete |
| Д2 | обход санитайзера slash-формами | важное | 1.4 | S | латентный XSS, payload анонимно в API |
| Д3 | IDOR: под-ресурсы и пулы API | важное | 1.6 (+1.2) | M | detail-эндпоинт поста защищён; +веб `NotePolicy` |
| Д4 | API: бан/2FA/verified не действуют, ability `admin` по паролю | важное | 1.5 | M | веб защищён, дыра только API |
| Д5 | загрузка через API без валидации | важное | 1.7 | M | XSS-цепочка гасится CSP |
| Д6 | `SESSION_SECURE_COOKIE=` пусто → нет Secure в prod | важное | 2.2 | S | подтверждено |
| Д7 | dev-стек: порты/пароли наружу, Redis без пароля | важное | 3.2 | S | критично на Linux-хосте |
| Д8 | нет prod-контура; образ невоспроизводим из клона | важное | 3.1 | L | усилено: `public/build` + `.env`/`APP_KEY` |
| Д9 | тесты в Docker идут в dev-БД и очищают её | важное | 2.1 | S | +`preventLazyLoading`, +CI таргетит `moobooru_develop` |
| С1 | нет `trustProxies`/XFF → глобальные лимиты login/register | важное | 3.3 | S | усилено: блокировка входа для всех |
| С2 | IP-баны не применяются | среднее | 4.1 | M | подтверждено |
| С3 | `Host` не валидируется → отравление ссылок | среднее | 3.3 | S | подтверждено |
| С4 | API-логин: лимит только по IP | важное | 1.5 | S | подтверждено |
| С5 | нет лимитов в вебе (DMail/заметки/форум/жалобы/`users.search`) | среднее | 4.1 | M | API под 300/мин |
| С6 | токены Sanctum вечные, не отзываются | важное | 1.5 | M | «без префикса» — нет переменной в `.env.example` |
| С7 | `/health` раскрывает исключения и очередь | среднее | 4.1 | S | подтверждено |
| С8 | `API_PUBLIC_READ=false` не закрывает чтение | среднее | 1.6 | S | defense-in-depth |
| С9 | `pending`/`flagged` виден гостю | важное | 1.2 | S | усилено: без auth, по ULID |
| С10 | `vote`/`favorite`/`flag` без `view`; в API нет политик | важное | 1.2+1.6 | M | усилено: обход permissions и автофлага |
| С11 | нет ограничения сложности веб-поиска | среднее | 4.2 | S | в API лимиты уже есть; нет `statement_timeout` |
| С12 | Reverb wildcard origins, лимиты выключены | среднее | 4.2 | S | подтверждено |
| С13 | нет своего `config/cors.php` | несрочное | 6.4 | S | переоценено (`supports_credentials=false`) |
| С14 | Horizon открыт гостю в `local` | среднее | 4.2 | S | подтверждено на стенде |
| С15 | `session_hash` без соли; внешний скрипт без SRI | несрочное | 6.1 | S | реальна SRI-часть |
| С16 | Imagick без лимитов/policy, декодирование в HTTP | среднее | 5.1 | M | policy Debian проверить в образе |
| С17 | до 60 повторных декодирований | среднее | 5.1 | S | подтверждено |
| С18 | видео без лимитов, `timeout=3600`, `tries=3` | среднее | 5.2 | M | +превью в полном разрешении |
| С19 | `inline` без `Content-Disposition`; `private`→`public` | среднее | 1.1 | S | Cache-Control-часть слабее (`no-store` остаётся) |
| С20 | S3: `visibility`/`url()` | несрочное | 6.4 | S | недостижимо сейчас |
| С21 | `.dockerignore` тащит dev-данные в prod-слой | среднее | 3.4 | S | 61 файл / 2.79 МБ |
| С22 | тексты ошибок job | несрочное | 6.3 | S | переоценено (только стафф) |
| С23 | `file_ext`/расширение от клиента | среднее | 1.7 | S | подтверждено |
| С24 | нет пиннинга образов/PECL/Node | среднее | 3.4 | M | влияет на делегаты imagick |
| С25 | `-dev`-тулчейн в prod-слое | среднее | 3.4 | M | проблема — поверхность, не размер |
| С26 | root + bind-mount `.env` | среднее | 3.2 | M | усилено: чтение `APP_KEY`/пароля БД |
| С27 | нет healthcheck у app/nginx/horizon/reverb | среднее | 3.1 | M | сузить: у postgres/redis/mailpit есть |
| С28 | нет лимитов/ротации логов | среднее | 3.2 | S | подтверждено |
| С29 | лимиты nginx/PHP не согласованы | среднее | 3.3 | S | подтверждено |
| С30 | нет активного `php.ini` | среднее | 3.3 | S | `display_errors` — CLI-артефакт, проверить FPM |
| С31 | один `app.ini` для FPM и CLI | среднее | 3.3 | S | конфликт только по `memory_limit` |
| С32 | `retry_after=90` при `timeout=3600` | среднее | 5.2 | S | подтверждено |
| С33 | `package:discover` неявный | среднее | 3.1 | S | подтверждено |
| С34 | nginx-гигиена (`server_tokens`, кэш, `deny`) | среднее | 3.3 | S | `deny` уже даёт гейт Laravel |
| С35 | README «быстрый старт» невыполним | среднее | 2.2 | S | `cp .env` есть в разделе «без Docker» |
| С36 | `MAIL_MAILER: log` перебивает `.env` | среднее | 2.2 | S | усилено: письма (в т.ч. сброс) в лог |
| С37 | `VITE_USE_POLLING` не читается | несрочное | 2.2/6.3 | S | подтверждено |
| С38 | дубль `CREATE EXTENSION pg_trgm` | среднее | 5.2 | S | trusted, superuser не нужен |
| С39 | CI job `docker` без пиннинга/сканов/smoke | среднее | 3.4 | S | подтверждено |
| С40 | `.env.example`: строка 143 фатальна + локальные значения | важное (143) / среднее | 2.2 | M | `FORTIFY` в `phpunit.xml` — осознанно |
| Н1 | `%`/`_` не вырезаются в API-поиске | несрочное | 6.2 | S | строки сдвинуты |
| Н2 | 500 вместо 404 на `/media`, нет троттлинга | среднее | 1.1 | S | усилено: анонимный генератор 500-х |
| Н3 | `creator_id = null` в ответе форума API | несрочное | 6.2 | S | подтверждено |
| Н4 | регистрация без роли `user` | важное | 1.3 | S | усилено: 403 на основные действия |
| Н5 | парольная политика только в `production` | среднее | 4.2 | S | подтверждено |
| Н6 | комментарий про `tokenCan()` | несрочное | 6.2 | S | подтверждено |
| Н7 | латентный обход `ability:*` при `statefulApi()` | несрочное | 6.4 | S | сейчас неактуально |
| Н8 | `RegeneratePreviewsJob` | среднее | 5.2 | M | сейчас мёртвый код |
| Н9 | `strip => false` → EXIF/GPS | среднее | 5.1 | S | +конверсии не стрипают вообще |
| Н10 | cookie темы без `SameSite`/`Secure` | несрочное | 6.1 | S | подтверждено |
| Н11 | `{@html link.label}` | несрочное | 6.1 | S | подтверждено |
| Н12 | `noImplicitAny: false`; `ui/*` вне линта | несрочное | 6.1 | S | подтверждено |
| Н13 | `@laravel/passkeys` | несрочное | 6.3 | S | бэкенд Passkeys намеренный |
| Н14 | `UserPicker` без `response.ok` | несрочное | 6.1 | S | подтверждено |
| Н15 | `author.id`/тело в публичных каналах | среднее | 4.2 | M | тянет `types/events.ts` + ТЗ |
| Н16 | `"php": "^8.3"`, `allow-plugins` | несрочное | 6.2 | S | php не пиннится в `platform` |
| Н17 | Dependabot без docker-экосистемы | среднее | 3.4 | S | подтверждено |
| Н18 | нет `config/route/view:cache` | среднее | 3.1 | M | `validate_timestamps=0` без сброса |
| Н19 | дубли `environment` в compose разошлись | среднее | 3.2 | M | усилено: рассинхрон транспорта почты |
| Н20 | no-op монт медиа | несрочное | 6.2 | S | подтверждено |
| Н21 | nginx `location ~ \.php$` без `try_files` | среднее | 3.3 | S | переоценено, латентно |
| Н22 | `.dockerignore` исключает `views`/`logs` | несрочное | 6.3 | S | по сути не дефект |
| Н23 | расхождения `.env` ↔ `.env.example` ↔ ТЗ | несрочное | 2.2/6.3 | M | влияние ниже заявленного |
| Н24 | `phpunit.xml` без `APP_KEY`/кред БД | несрочное | 2.1 | S | подтверждено |
| Н25 | `Makefile` `npm-dev` поднимает второй Vite | несрочное | 6.2 | S | подтверждено |

---

*Документ подготовлен по результатам чтения [`CODE_REVIEW_2026-11-23.md`](CODE_REVIEW_2026-11-23.md) и независимой перепроверки всех 74 замечаний по исходникам проекта (5 параллельных линий проверки). Код проекта не изменялся: создан только этот файл. Замечания, у которых реальное влияние отличается от заявленного, отмечены в §1.2–1.3; план учитывает скорректированные приоритеты.*
