# Прогресс работ (память между сессиями)

> Этот файл — «передачка» между вечерами. Агент читает его **в начале** работы и обновляет **в конце** каждого блока.
> Последнее обновление: **2026-11-26, вечер.** Проект переименован в **Larabooru**; репозиторий — **публичный** `https://github.com/alexrzl/larabooru`. **Все AI-фазы 1–11 закрыты** (последняя — AI-11 «Финальная сборка»), **Фазы разработчика 1–10 закрыты** (7 — API v1 17/17, 8 — аналитика 12/12, 9 — безопасность 22/22, 10 — оптимизация 12/12). Открыто только: **Фаза 0** (1 пункт — выбор хостинга prod), **Фаза 11** (E2E/нагрузка — **4 из 5**, открыт realtime) и **Фаза 12** (деплой, 8 пунктов — ждёт хостинг). Проверки: **672 теста**, PHPStan 0, `TODO:` в коде — 0.
> **Вечер 2026-11-26: стенд на Ubuntu 26.04 и правки по фидбеку владельца.** Развёрнут отдельный VPS (1 vCPU, 2 ГБ RAM, 20 ГБ SSD) **без Docker**: PHP 8.5 + imagick/intl/pgsql/redis, PostgreSQL 16 из PGDG, Redis 8, nginx 1.28, ImageMagick 7, ffmpeg, Horizon и Reverb под supervisor, cron `schedule:run`; `VITE_REVERB_*` прописаны литералами (vite-plus не разворачивает `${…}`), Reverb наружу на :8080. Правки: **тема** — переключатель «День/Ночь/Система» и ссылка на палитры в меню пользователя, `/settings/appearance` без требования `verified`; **теги** — вставка и набор списка (пробел/запятая разделяют, подчёркивания сохраняются), копирование списка, окно редактирования прямо из списка, предпросмотр алиасов/импликаций (`GET /api/v1/tags/resolve` на том же `TagResolverService`) и возврат в список после сохранения; **посты** — видео `loop`, редактор заметок за кнопкой «Добавить/Управлять заметками», превью 400×400 WebP q90; **админка** — «Подробнее» открывает окно пользователя (роль + бан), `BanController::store` возвращает туда, откуда пришли; **медиа** — для анимированных GIF/WebP конверсии Media Library отключены: превью статичное (первый кадр, 24.8 КБ вместо 6 МБ) и sample анимированный (≤48 кадров, ≤1000 px); масштабирование только вниз (`thumbnailImage` апскейлил и ронял очередь по OOM). Real-time проверен end-to-end: WS-клиент с Origin стенда получает `CommentPosted` после реального `POST /posts/{ulid}/comments`. Починены 11 ошибок PHPStan в `DemoContentSeeder` (`imagecolorallocate` возвращает `int|false`) и стиль Pint. Приёмка: **672 passed (3393 assertions)**, Pint PASS (574 файла), PHPStan L7 — 0, svelte-check 0/0, CI run #174 (`7d18aba`) зелёный. Открытые мелочи: браузерная проверка комментария без F5; PHP 8.5 на стенде против 8.4 в прод-образе.
> **День 2026-11-26: модальные формы (батч 1 из 3).** Макеты согласованы и лежат в [`docs/design/modals/`](design/modals/SPEC.md) (спецификация + PNG). Реализована инфраструктура: `resources/js/lib/modals.ts` (query `?modal=create|edit|delete`, deep link, «назад» закрывает), `components/modals/EntityModal.svelte` (размеры S/M/L/XL, лист снизу на <640px, dirty-guard, состояние отправки, футер с формой через `form=`), `ConfirmDialog.svelte`. **Пилот — пулы:** создание со списка (`/pools?modal=create`), редактирование со страницы пула (`/pools/{ulid}?modal=edit`), старые `/pools/create` и `/pools/{ulid}/edit` редиректят в `?modal=…`; `Pools/Create`/`Pools/Edit` удалены, контракт props обновлён. Тесты: `CommunityPagesTest` +2 (редиректы, props), E2E `pools-modal.spec.ts` — **2/2** (создание, ESC, редактирование, dirty-guard). Проверки: svelte-check 0/0, `tsc` 0, `vp check` 0, Pint/PHPStan 0. **Дальше — батч 2** (художники, форум, DMail, теги, админ-баны) и **батч 3** (посты: загрузка/редактирование).
> **День 2026-11-26: модальные формы (батч 2 из 3).** Переведены **художники** (создание на списке, редактирование на странице художника), **форум** (новая тема на списке, редактирование на странице темы; ответ остался встроенным), **DMail** (новое сообщение на «Входящих»), **теги** (редактирование на странице тега; в `Tags/Show` добавлен prop `categories`), **админ-баны и IP-баны** (создание на списках). Старые страницы `*/create` и `*/edit` редиректят в `?modal=…`, файлы `Create.svelte`/`Edit.svelte` удалены, `docs/props-contract.md` обновлён. Тесты: `tests/Feature/Pages` + `tests/Feature/Auth` — **159 passed (1213 assertions)**; E2E `entity-modals.spec.ts` — **1/1** (художник: создание + редактирование). Проверки: svelte-check 0/0, `tsc` 0, `vp check` 0 (55 файлов формат), Pint 569, PHPStan 0. **Остался батч 3** — посты (загрузка/редактирование + удаление).
> **День 2026-11-26: модальные формы (батч 3 из 3 — посты).** Загрузка поста — модалка на списке (`/posts?modal=create`, две колонки: `UploadZone` + теги/рейтинг/видимость/источник), редактирование — модалка на странице поста (`/posts/{ulid}?modal=edit`, табы «Основное/Теги», удаление через `ConfirmDialog`). `PostController::index` отдаёт `limits`/`extensions`, `create`/`edit` редиректят в `?modal=…`, страницы `Posts/Create`/`Posts/Edit` удалены, `docs/props-contract.md` обновлён, E2E-хелпер `uploadPost` переведён на модалку. Тесты: `PostUploadTest` + `PostPagesTest` — **13 passed (163 assertions)**; E2E `post-upload-modal.spec.ts` — **1/1**, `pools-modal` — **2/2**, `entity-modals` — **1/1**. `posts-flow` падает на логине второго пользователя (флейк лимитера логина в локальном стенде, к модалкам отношения не имеет). Проверки: svelte-check 0/0, `tsc` 0, `vp check` 0, Pint/PHPStan 0.
> **Демо-аккаунты (2026-11-26):** `DatabaseSeeder` теперь **всегда** создаёт документированных героев (`raziel@example.com` — admin, `kain@example.com` — moderator, `moebius`/`vorador`/`janos`/`catherine@example.com` — user; пароль `password`), а не только при `SEED_TEST_DATA=true`. Причина: после пересоздания dev-БД (переименование) `migrate --force` + `db:seed` шли без флага, и вход на стенде «не работал». Объёмные данные (50 постов и т.д.) по-прежнему только по флагу; регресс-тест `tests/Feature/Seeders/DatabaseSeederTest.php` (25 assertions).
> **Демо-«рыба» контента (2026-11-26):** `DemoContentSeeder` создаёт связный набор: 4 автора (raziel, catherine, moebius, vorador) с записями в реестре художников и ссылками, **24 поста** с реальными файлами на диске `media` (оригинал/превью/сэмпл, градиенты с подписью), 60 комментариев, 50 голосов, 24 избранного, 4 темы форума (18 сообщений, закреплённая/закрытая), 3 пула (19 постов), 3 треда DMail, 2 заметки, алиасы/импликации (в т.ч. pending), подписка на тег и чёрный список. Среди постов есть `pending`, `unlisted`, `private` и один дочерний (`parent_id`). Запуск: `php artisan db:seed --class=DemoContentSeeder --force` (идемпотентно — повторный запуск пропускается по маркеру `source`). **Побочно закрыт реальный баг:** nginx-локация статики по расширению перехватывала `/media/...jpg` и отдавала 404 (медиа должен отдавать Laravel) — добавлен `location ^~ /media/`, превью и оригиналы снова отдаются `200 image/jpeg`; это же было «хвостом» Фазы 11 про `preview.jpg`.
> **Демо-«рыба», расширение (2026-11-26):** добавлены **видео-пост** (WebM-оригинал из фикстуры E2E + кадр-превью и сэмпл через `ffmpeg`; MP4-поток в текущем стенде зависал, поэтому демо на `.webm`), **аватары** всех шести героев (256×256 PNG, `avatars/{id}.png`, отдаются через `/media`), **жалобы** (1 в очереди + 1 разобранная), **бан и IP-бан**, **действие модерации**, **3 задачи очереди** (completed/failed/running), **48 событий аналитики** с пересборкой дневных агрегатов (`AggregateDailyAnalyticsJob` — типы `posts.uploaded`, `posts.viewed`, `comments.posted`, `searches.count`, `users.registered`), репутация (2 записи), 5 IP-логов и спам-комментарий. Полный набор: 25 постов, 62 комментария, 3 пула, 4 темы форума; админские страницы `/admin/flagged`, `/admin/bans`, `/admin/ip-bans`, `/admin/jobs`, `/admin/analytics` показывают данные.
> **Фавикон Larabooru (2026-11-26):** концепция **G «Сетка постов»** — сетка 2×2, три белые плитки (`#fafafa`) и **оранжевая плитка поднята в правый верхний угол** (`#f97316`), поэтому белые складываются в «L». Реализовано **только в SVG** (`public/favicon.svg`, 456 байт), в `<head>` одна ссылка `type="image/svg+xml" sizes="any"`. Устаревшие `public/favicon.ico` и `public/apple-touch-icon.png` (логотип фреймворка) удалены, регресс-тест `tests/Feature/Pages/FaviconTest.php` (10 assertions). **Логотип в интерфейсе** (`AppLogoIcon.svelte` — вход, карточка, сайдбар, шапка) заменён на ту же марку: плитки наследуют `currentColor`, акцентная — `#f97316`. Исходники концепций и сравнение — `larabooru-favicon/concepts/` (вне репозитория).
> **День 2026-11-26: переименование в Larabooru.** GitHub-репозиторий `alexrzl/moebooru` переименован в **`alexrzl/larabooru`** и открыт (**PUBLIC**). Внутри: имя продукта (`APP_NAME=Larabooru`, заголовки страниц, футер, уведомления), каталоги `larabooru/` и `larabooru.develop/`, Docker-образы (`larabooru-app:dev`, `larabooru-prod:local`, `larabooru-base`), БД (`larabooru_develop`, `larabooru_develop_test`), пользователь PostgreSQL `larabooru`, Reverb (`larabooru-local*`), Redis-пароль, префикс Sanctum-токенов, CI/GHCR/dependabot, фикстуры E2E и k6. Ссылки на **оригинальный** Moebooru («как в оригинальном Moebooru» — дефолты user_settings, ADR-0010) сохранены намеренно. Стенды пересозданы под новыми именами: dev :8000 и prod :8001 (смоук зелёный: `/health`, `/horizon` 403, `/media/nosuch` 404, чужой `Host` 400); dev-БД засеяна (`test@example.com` / `password`, 12 пользователей), старые тома `moeboorudevelop_*` оставлены как резерв. Коммиты: `f2e4da2` (контент, 50 файлов, 179 строк), `5b6ea5b` (каталоги, 902 renames), `a357d16` (CI: Redis без AUTH + `apt-get upgrade` в базовом образе), `0839709` (CI-only дефекты: XML-пролог HTML-санитайзера, int-касты конфига Reverb). **Приёмка после переименования:** полный прогон — **664 passed (3316 assertions)**, PHPStan 0, Pint PASS, `vp check` 0; dev-стенд :8000 и prod-контур :8001 пересозданы и отвечают; **публичный CI — зелёный** (run `45797015804`: «Сборка образа» и «Тесты и проверки»). По пути к зелёному CI исправлены 4 дефекта, видимые только в CI: Redis без AUTH (`.env.example` задаёт пароль), 3 HIGH CVE в базовых пакетах Debian (`apt-get -y upgrade` в базовой стадии), XML-пролог `<?xml …>` в выводе HTML-санитайзера и потеря ведущего текста перед первым тегом при `LIBXML_HTML_NOIMPLIED` (разбор перенесён в явную обёртку), строковый `max_connections` из `env()` (int-касты в `config/reverb.php`).
> **Ночь 2026-11-23:** выполнена **Волна 1 пост-ревью** ([`CODE_REVIEW_2026-11-23.md`](../CODE_REVIEW_2026-11-23.md), 74 замечания) — 7 батчей, коммиты `bd2571c`…`5f74549`; разбор и план — `CODE_REVIEW_REMEDIATION_PLAN_2026-11-23.md`. Дальше: **Волна 2** (тестовое окружение Д9 + env-контур С40/Д6) и **Волна 3** (развёртывание в Docker Д7/Д8/С1).
> **День 2026-11-24:** **Волна 2 пост-ревью закрыта** — Д9 (тесты в Docker шли в `local` и чистили dev-БД), Н24, С40 (фатальная строка `.env.example` — свежий клон и CI падали), Д6, С35, С36, С37; коммиты `54bcbd6`, `3e7ea69`. Приёмка: **610 passed** в контейнере без `-e`-переопределений. Плюс вне ревью: фикс сидинга полного стенда (`WithoutModelEvents` + NOT NULL `posts.ulid`, коммит `20b2ec6`) и восстановление dev-БД. Дальше: **Волна 3** (Д7/Д8/С1 — контур развёртывания в Docker).
> **2026-11-24 (продолжение):** **Волна 3 закрыта целиком** — prod-контур (Д8), hardening dev-стека (Д7), прокси/хосты/nginx/PHP (С1/С3), пиннинг и CI (С24/С39/Н17); коммиты `73448a5`, `9e1ed46`, `d405fbf`, `883322e`, `e345016`. Приёмка: 612 passed, PHPStan 0, pint 540, смоук prod-контура на :8001. **Вне ревью найдена и исправлена поломка входа:** `URL::forceRootUrl()` зашивал `APP_URL` в JS-бандл Wayfinder, поэтому на prod (`:8001`) формы уходили на `:8000` и «кнопка входа не работала» — теперь генерация Wayfinder даёт относительные пути, прогон 614 passed.
> **Ночь 2026-11-25:** **Волна 4 пост-ревью закрыта** — доступ и лимиты: IP-баны (`EnsureIpIsNotBanned`), лимитеры интеракций, `/health` без деталей (С2, С5, С7); потолки веб-поиска и `statement_timeout` (С11); Reverb origins/rate limiting, CORS, гейт Horizon, парольная политика `staging`, `author.handle` в публичных событиях (С12, С13, С14, Н5, Н15); коммиты `586d812` (4.1), `5981646` (4.2a), 4.2b — `1e11772`. Приёмка: **636 passed (3227 assertions)**, PHPStan 0, Pint 555 файлов, svelte-check 0/0. Дальше — **Волна 5** (медиа и очереди).
> **Утро 2026-11-25:** **Волна 5 пост-ревью закрыта** — медиа и очереди: `policy.xml` с запретом опасных кодеров и лимиты Imagick, валидация по заголовку без декодирования в FPM (С16), кадры анимации без передекодирования (С17), `strip` EXIF в производных (Н9); лимиты видео 900 с / 4096 px через ffprobe (С18), `retry_after` 1860 > таймаутов Horizon (С32), переписан `RegeneratePreviewsJob` + команда (Н8), `pg_trgm` — один источник (С38); коммиты `f7c6bd1` (5.1), `b761e67` (5.2). Приёмка: **649 passed (3261 assertions)**, PHPStan 0, Pint 562 файла; dev-образ пересобран, `policy.xml` проверен вживую (PS/MVG отбиваются).
> **День 2026-11-25:** **Волна 6.1 пост-ревью закрыта** (фронт-гигиена: Н10, Н11, Н12, Н14, С15) — метки пагинации декодируются на сервере (raw-HTML-сток `{@html}` убран), `noImplicitAny: true` + линт `components/ui/*`, `response.ok` в `UserPicker`, allowlist cookie внешнего вида + `SameSite`/`Secure`, HMAC для `session_hash`/`ip_hash` и SRI/allowlist хостов для внешней аналитики; коммит `a1e2abd`. **Вне батча найдено и исправлено:** лимит `time` в `policy.xml` (Волна 5) считается накопительно на процесс и фаталом убивал долгоживущие PHP-процессы — лимит убран (`c7aced9`), dev-образ пересобран. Приёмка: **651 passed (3275 assertions)**, PHPStan 0, Pint 563 файла, svelte-check 0/0, `vp check` 0, build OK. Дальше — батчи 6.2–6.4.
> **День 2026-11-25 (продолжение):** **Волна 6.2 пост-ревью закрыта** (мелкие дефекты: Н1, Н3, Н6, Н16, Н25) — wildcard'ы `%`/`_` вырезаются из поискового термина общим `SearchTerm` (API художников больше не принимает шаблон), API форума пишет `creator_id` (автор ответа не теряется), комментарий в `EnsureApiAbility` приведён в соответствие с Sanctum и Н7, `composer.json` — `php ^8.4` без инертного `php-http/discovery` (`lock` пересобран), `make npm-dev` поднимает сервис `vite` вместо второго процесса; коммит `b1f24ea`. Приёмка: **654 passed (3287 assertions)**, PHPStan 0, Pint 565 файлов. **Находка:** `composer audit` — 6 advisories в `web-auth/webauthn-lib` (транзитивный для выключенных Passkeys) — в «Хвосты». Дальше — батчи 6.3–6.4.
> **День 2026-11-25 (вечер):** **Волна 6.3 пост-ревью закрыта** (документация и зависимости: Н23, Н13, С22) — в `.env.example` добавлены 9 ключей проекта + страж-тест «все `env()` из конфигов задокументированы», мёртвый `@laravel/passkeys` убран из npm (исторические 12 high в `npm audit` больше не воспроизводятся — сейчас 0), абсолютные пути в ошибках задач маскируются (`ErrorText`), `web-auth/webauthn-lib` 5.3.12 → 5.3.17 (закрыты 6 advisories, `composer audit` чист); коммит `7a1e7c1`. Приёмка: **660 passed (3296 assertions)**, PHPStan 0, Pint 567 файлов, svelte-check 0/0, vp check 0, build OK. Дальше — батч 6.4.
> **День 2026-11-25 (вечер, продолжение):** **Волна 6.4 закрыта, Волна 6 закрыта целиком (4/4)** — `EnsureApiAbility` стал fail-closed без токена доступа (Н7) + страж `statefulApi()`; заготовка S3 переведена в приватный режим с подписанными ссылками (С20); остатки С24/Н18 сознательно отложены (план §7); коммит `e63e61b`. Приёмка: **663 passed (3301 assertions)**, PHPStan 0, Pint 567 файлов. **Итог ревью: все 74 замечания закрыты либо отложены с обоснованием.**
> **День 2026-11-25 (вечер, финал):** **prod-образ пересобран** из текущего `main` и пересоздан контур на :8001 — в артефакте работают фиксы Волн 4–6.4, смоук зелёный (`/health` без деталей, `/docs` только админ, `/horizon` 403, `/media/nosuch` 404, `Host: attacker.test` 400, заголовки безопасности, CORS/Reverb из конфигов, `policy.xml` без `time`, `git`/`composer` отсутствуют). **Находка и фикс:** в образе оставался `composer` — purge бил по `/usr/local/bin`, а бинарник в `/usr/bin`; удаление перенесено после `dump-autoload` (`45c0e3f`).
> **День 2026-11-25 (ночь):** **начата Dev-Фаза 11** — закрыты `tsc --noEmit` (в проверках) и покрытие **91.3%** (порог 80%); каркас Playwright с 7 сценариями (1 зелёный, 1 skipped, 5 в доводке), k6-скрипты готовы (не прогнаны), ZAP не запускался. **E2E нашёл и закрыл 4 реальных дефекта:** фильтр `GET /api/v1/posts?tags=` всегда пустой, форма комментария на странице поста била в `/posts/0/comments`, DMail real-time не подключён, лимит регистрации 3/час был жёстко зашит. Приёмка: **664 passed (3312 assertions)**, tsc 0, svelte-check 0/0, `vp check` 0.

## Итог дня 2026-11-23 (коротко)

| Что | Результат |
|-----|-----------|
| **Фаза 7 (API v1) — ЗАКРЫТА (17/17)** | Остаток: `store`/`update` предложений алиасов и импликаций, `GET/POST /api/v1/artists/{ulid}/urls` (дедупликация по `normalized_url`), документация вместо Scribe — `GET /api/v1/openapi.json` (спецификация генерируется из маршрутов) и `GET /docs` (HTML, в prod только админ). Тесты `TagProposalsApiTest` (7), `OpenApiTest` (2). Коммиты `6765962`, `03d3a1b` |
| **AI-Фаза 9 — ЗАКРЫТА (5/5)** | 8 доменных файлов переводов (`posts/tags/forum/pools/notes/dmails/users/admin`, ru+en) — **118 ключей** перенесены из `common`, JS переведён на `<module>.*`; `validation`/`auth` проверены. Ловушка: префиксная замена `common.favorite` задела общий `common.favorites` → граница слова `(?![\w])`. Проверка: 263 ключа без пропусков. Коммит `6a268e5` |
| **Dev-Фаза 8 — ЗАКРЫТА (12/12)** | A+B: `config/analytics.php`, `AnalyticsService::track()` (очередь, хэши IP/сессии), `RecordAnalyticsEventJob`, middleware `TrackPageView`, слушатель `RecordAnalyticsEventListener` (`Registered`, `CommentPosted`, `PostStatusChanged`), `searches.count` из поиска, `AggregateDailyAnalyticsJob` (03:00, 6 метрик, `AnalyticsUpdated`), `PruneAnalyticsEventsJob` (90 дней, BRIN). C+D: дашборд с периодом (1/7/30/90/365 + `from`/`to`), серии, топ-20 тегов (bar), топ-10 постов, графики инлайновым SVG (LayerChart/Chart.js не ставили — нет сети), внешняя аналитика Plausible/Umami в `AppLayout` только в prod. Тесты `AnalyticsTest` (10), `AnalyticsDashboardTest` (4), `ExternalAnalyticsTest` (1). Коммиты `852f306`, `989c7a1` |
| **Dev-Фаза 9 — ЗАКРЫТА (22/22)** | A: свой `HtmlSanitizer` (DOMDocument + whitelist) и трейт `SanitizesHtml` на `Comment/ForumPost/Note/Dmail/Pool`; B: лимиты `upload` 10/час (60/час стаффу), `search` 30/мин, `comment` 20/час, `login` 5/мин (email+IP); C: `SecurityHeaders` (CSP с Vite/Reverb, X-Frame-Options, nosniff, Referrer/Permissions-Policy, HSTS в prod); D: `UrlGuard` (SSRF), `config/hashing.php` (Argon2id), secure-cookies в prod, аудит `role_update`/`tag_alias_approve`/`tag_implication_approve`. Тесты `HtmlSanitizerTest` (4), `RateLimitTest` (5), `SecurityHeadersTest` (4), `SecurityHardeningTest` (7). Коммиты `6abd78f`, `b2775f1`, `ca29a58`, `ebf2760`, `71d5aeb` |
| **AI-Фаза 10 — ЗАКРЫТА (8/8)** | `RelationCoverageTest` — **79 тестов моделей** (все 37 моделей: создание + связи, полиморфные, pivot, касты), приёмка `AiPhase10AcceptanceTest` (матрица ролей, JSON:API, `tags_array`, делегирование в Actions, паритет ru/en). Коммит `9b2582d` |
| **Dev-Фаза 10 — ЗАКРЫТА (12/12)** | Индексы подтверждены тестом по `pg_indexes` (GIN `search_vector`/`tags_array`, B-tree `posts(status, created_at DESC)`, `comments(post_id, created_at)`, `dmails(to_id, has_seen)`, BRIN агрегатов, unique `md5`/`tags.name`/`tags.slug`); планы запросов — `IndexesAndPlansTest` (list/теги/полнотекст идут по своим индексам при `enable_seqscan=off`); `config/performance.php`: `preventLazyLoading` + лог запросов > `SLOW_QUERY_MS`; кэш топ-тегов дашборда; `LazyLoadingTest` (13 маршрутов без N+1). CDN-заголовки `/media/*` и `loading=lazy` уже были. Коммит `c2eb9e0` |
| Проверки на конец дня | `php artisan test` — **558 passed** (2900 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **538 файлов** · `svelte-check` — **0/0** · `vp check` — чисто · `npm run build` — OK · `app:check-translations` — 274 ключа без пропусков · `TODO:` в `app/` — **0** |
| Уроки дня | (1) FormRequest с route-параметром в API не видит модель → ложный 403; в API-контроллере нужен явный `Gate::authorize()`. (2) Маршрут, вставленный не в ту `ability`-группу, отвечает «Missing token ability» — проверять `route:list`. (3) `DOMDocument` добавляет подразумеваемый `<p>` и утекает `<?xml encoding>` — оборачивать во временный `<div>` и срезать обёртку. (4) `env()` вне `config/` запрещён PHPStan — выносить в конфиг. (5) `expect()->toContain($a, $b)` — второй аргумент это ещё одна подстрока, а не сообщение. (6) `Actions` объявлены `final` — моком не подменяются. |
| Git | `6765962`, `03d3a1b`, `6a268e5`, `852f306`, `989c7a1`, `6abd78f`, `b2775f1`, `ca29a58`, `ebf2760`, `71d5aeb`, `9b2582d`, `c2eb9e0`, `b1d7f21` — всё запушено в `origin/main` |

## Пост-ревью 2026-11-23 (ночь): Волна 1 — ЗАКРЫТА (7/7)

Разбор 74 замечаний ревью — в `CODE_REVIEW_REMEDIATION_PLAN_2026-11-23.md` (триаж: **16 важных / 38 средних / 20 несрочных**, 6 волн).
Выполнена **Волна 1 «закрыть утечки и поломки»** — все 7 батчей, каждый отдельным коммитом:

| Батч | Что сделано | Коммит |
|------|-------------|--------|
| **1.1** Медиа-эндпоинт (Д1, Н2, С19) | `/media/{path}` отдаёт только файл, привязанный к владельцу (пост через `post_files`/`post_frames` или профиль через `user_profiles.avatar_path`); владелец-пост ищется `withTrashed()`, решение принимает `PostPolicy::view()`; путь принимается только каноническим (расхождение нормализации Flysystem и точного сравнения в БД закрыто); `PathTraversalDetected` → 404 вместо 500; не-медиа типы (HTML/SVG) — `Content-Disposition: attachment`; приватное больше не помечается `public`; `throttle:media`; команда `media:prune-temporary` по расписанию для брошенных `tmp/*` | `bd2571c` |
| **1.2** Политики видимости (С9, С10, Д3-веб) | `PostPolicy::view()`: `pending`/`flagged`/удалённые — только стаффу; `vote`/`favorite`/`flag` требуют видимости содержимого (при этом `pending` по-прежнему даёт ошибку валидации из Action, как в `VoteTest`); `NotePolicy::view()` учитывает видимость родительского поста | `a514e26` |
| **1.3** Роль при регистрации (Н4) | `CreateNewUser` выдаёт роль `user`: новый аккаунт больше не получает 403 на голос/избранное/жалобу/комментарий | `fb847ff` |
| **1.4** Санитайзер (Д2) | Ранний выход срабатывал по шаблону с обязательным пробелом после имени тега → `<svg/onload=…>`, `<img/src=…>` не санитизировались. Теперь разметкой считается тег с закрывающим `>`, plain text (`< 3`, `a<b`) не трогается | `16aa9ee` |
| **1.5** Аутентификация API (Д4, С4, С6) | `not-banned` подключён ко всем группам `api` (и отдаёт 403 JSON, а не редирект); `AuthController::login` проверяет активный бан и подтверждённый e-mail; ability `admin` не выдаётся стаффу с включённым 2FA; `BanUserAction` и смена/сброс пароля отзывают токены; срок жизни токена `SANCTUM_EXPIRATION` (30 дней) + `SANCTUM_TOKEN_PREFIX`; `DELETE /api/v1/auth/tokens/{id}`; лимитер `api-login` 5/мин на email+IP | `f3c0592` |
| **1.6** Видимость в API v1 (Д3, С8, С10) | `Gate::authorize('view', …)` в комментариях/заметках/истории версий; список пулов фильтруется как в веб-версии, `show` пула проверяет политику и не раскрывает невидимые посты (новый скоуп `Post::visibleTo`); спам-комментарии — только стаффу; `Gate::authorize` в vote/favorite/flag; `api.public_read=false` закрывает **все** GET (`EnsureApiReadAccess`). Попутно: на публичных read-маршрутах пользователь по токену не разрешался вообще (guard по умолчанию `web`) — добавлен `ResolveOptionalApiUser` | `318c9d8` |
| **1.7** Загрузка через API (Д5, С23) | API-загрузка переведена на `StorePostRequest` (те же `max:`, `mimes:`, `ImageFileRule`/`VideoFileRule`, что в вебе); расширение выводится из MIME (`App\Support\Media\MediaType` + карта `media.mime_extensions`), а не из имени от клиента — от него зависят обработчик, имя временного файла и `posts.file_ext` | `5f74549` |

**ВАЖНО: как прогонять тесты, пока не сделан батч 2.1.** `docker-compose.yml` задаёт контейнеру `app`
`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `BROADCAST_CONNECTION=reverb`, `MAIL_MAILER=log`,
а `phpunit.xml` без `force="true"` их не перебивает — это замечание **Д9**. Без переопределений тесты идут
в `APP_ENV=local` с очередью в Redis: 13 «падений» на ровном месте (`ProcessUploadedJobTest` и др.) и очистка **dev-базы**.

```bash
docker compose exec -T -e APP_ENV=testing -e DB_DATABASE=larabooru_develop_test \
  -e QUEUE_CONNECTION=sync -e CACHE_STORE=array -e SESSION_DRIVER=array \
  -e BROADCAST_CONNECTION=null -e MAIL_MAILER=array app php artisan test
```

**Проверки Волны 1:** прогоны по батчам — 218 (Auth/Pages/Security/Media), 143 (Api), 240 (Api/Pages) passed;
**финальный полный прогон — 604 passed (3051 assertions), 0 падений** (до правок было 558 тестов; +46 новых);
PHPStan level 7 — **0 ошибок** после каждого батча; `pint --test` — чисто; `app:check-translations` — 274 ключа.

**Дальше по плану:** Волна 2 (Д9 + Н24 + С40 + Д6: `force="true"` в `phpunit.xml`, `.env.example`, README/`make`),
затем Волна 3 (Д7/Д8/С1: prod-compose + entrypoint, hardening dev-стека, `trustProxies` + XFF в nginx).

### Чек-лист Волны 1 (пост-ревью) — отмечено сделанное

- [x] **1.1** Медиа-эндпоинт: владелец файла (пост/аватар), канонический путь, 404 вместо 500, `Content-Disposition`, приватный кэш, `throttle:media`, `media:prune-temporary` — коммит `bd2571c`
- [x] **1.2** Политики видимости: `pending`/`flagged`/удалённые — стаффу; `vote`/`favorite`/`flag`; `NotePolicy` — `a514e26`
- [x] **1.3** Роль `user` при регистрации — `fb847ff`
- [x] **1.4** Санитайзер: обход через slash-формы закрыт — `16aa9ee`
- [x] **1.5** API-логин (бан/e-mail/2FA), TTL и отзыв токенов, лимитер `api-login` — `f3c0592`
- [x] **1.6** Видимость в API v1: под-ресурсы, пулы, состав пула, `public_read`, опциональная аутентификация — `318c9d8`
- [x] **1.7** Валидация загрузки в API + расширение по MIME — `5f74549`
- [x] **Приёмка Волны 1:** полный прогон **604 passed** (3051 assertions), PHPStan level 7 — 0, `pint --test` — чисто, переводы 274 ключа
- [x] **Волна 2** — Д9 (тестовое окружение), Н24, С40, Д6, С35, С36, С37 — коммиты `54bcbd6`, `3e7ea69`
- [x] **Волна 3** — Д8 (prod-контур), Д7 (порты и пароли dev-стека), С1/С3 (прокси и хосты), С24/С39/Н17 (пиннинг и CI): **закрыта 4/4 батча** (`73448a5`, `9e1ed46`, `d405fbf`, `883322e`); попутно Н18, Н19, Н20, Н21, Н22, С21, С25 (частично), С26 (частично), С27, С28, С29–С31, С33, С34
- [x] **Волна 4** — средние «доступ и лимиты»: С2 (IP-баны), С5 (лимитеры интеракций), С7 (`/health` без деталей), С11 (потолки поиска и `statement_timeout`), С12 (Reverb origins), С13 (CORS), С14 (гейт Horizon), Н5 (парольная политика `staging`), Н15 (`author.handle` в публичных событиях) — коммиты `586d812`, `5981646`, 4.2b
- [x] **Волна 5** — медиа и очереди: С16 (лимиты Imagick + валидация по заголовку), С17 (кадры без передекодирования), Н9 (`strip` EXIF в производных), С18 (лимиты видео 900 с / 4096 px), С32 (`retry_after` > Horizon), Н8 (`RegeneratePreviewsJob` + команда), С38 (`pg_trgm` — один источник) — коммиты `f7c6bd1`, `b761e67`
- [ ] **Волна 6** — несрочные замечания по плану (фронт-гигиена, мелкие дефекты, документация/зависимости)

**Открытый вопрос владельцу:** `pending`/`flagged` посты сейчас видит **только стафф** — автор тоже теряет доступ
(буквальное прочтение С9; ср. `PostPolicy::update`, где автор правит свой пост). Переключается одной строкой в `PostPolicy::view()`.

## Пост-ревью 2026-11-24: Волна 2 — ЗАКРЫТА (2/2)

| Батч | Что сделано | Коммит |
|------|-------------|--------|
| **2.1** Тестовое окружение (Д9, Н24) | `phpunit.xml` форсирует `APP_ENV`/`DB_CONNECTION`/`DB_DATABASE`/драйверы/`APP_KEY` и **дублирует их блоком `<server>`**; `make test` передаёт `-e APP_ENV=testing -e DB_DATABASE=larabooru_develop_test`; CI таргетит тестовую БД (шаг `createdb` перестал быть мёртвым); README предупреждает, что тесты идут по `larabooru_develop_test`; страж-тест `TestingEnvironmentTest` (3) | `54bcbd6` |
| **2.2** Env-контур (С40, Д6, С35, С36, С37) | `.env.example`: закомментирована фатальная строка `MAIL_FILE_PATH=…, SENTRY_LARAVEL_DSN= (пусто)`, `FORTIFY_EMAIL_VERIFICATION=false` (ADR-0013), в prod-блоке `FORTIFY=true`/`SESSION_SECURE_COOKIE=true`, заглушки `REVERB_APP_*`; `config/session.php` — `filter_var(...)` (пустая переменная больше не перекрывает дефолт); compose: `MAIL_MAILER`/`APP_ENV`/`DB_DATABASE` из `.env` (С36) + `VITE_USE_POLLING` для сервиса `vite` (С37); README: `cp .env.example .env` первым шагом, Mailpit, сборка ассетов для prod; `vite.config.ts` читает `VITE_USE_POLLING`; тест `EnvExampleTest` (3) | `3e7ea69` |

**Главный вывод про механизм (важно для будущих прогонов).** `force="true"` в `phpunit.xml` пишет значения только в `putenv()` и `$_ENV`, а Laravel читает **`$_SERVER` первым** (phpdotenv: `ServerConstAdapter` → `EnvConstAdapter` → `PutenvAdapter`). `docker-compose.yml` задаёт контейнеру `APP_ENV=local` и redis-драйверы → они попадают в `$_SERVER` → одного `force` не хватало: тесты в контейнере продолжали идти в `local` и по dev-базе (первый прогон дал 85 падений, в т.ч. аналитику — задачи уходили в Redis). Лечение — блок `<server>` в `phpunit.xml`; страж-тест проверяет и `config()`, и `$_SERVER`, поэтому при удалении блока тесты упадут.

**Приёмка Волны 2:**
- **маркерный эксперимент (Д9):** dev-маркер цел, тестовый уничтожен, dev-БД не тронута (`users=12, roles=3, permissions=41, tags=20`);
- **полный прогон в контейнере без `-e`-переопределений — 610 passed (3072 assertions), 0 падений**; PHPStan level 7 — 0; `pint --test` — чисто; `svelte-check` — 0/0; `npm run build` — exit 0;
- `dotenv`-проба: `.env.example` парсится (109 переменных), контрольный опыт со старой строкой даёт `Failed to parse dotenv file. Encountered unexpected whitespace` — до правки свежий клон и CI действительно падали;
- `docker compose config --quiet` — валиден, интерполяция даёт `MAIL_MAILER: file` (а не жёсткий `log`).

**Побочная находка (не из ревью, кандидат в работу).** `SetLocale::handle` использует `$user?->getAttribute('locale')`, а модель, созданная фабрикой без `locale`, не держит атрибут в памяти → при `preventAccessingMissingAttributes` это исключение. Поэтому `PREVENT_LAZY_LOADING=true` в тестах включать нельзя (в `.env` он `false`). Починка: `$user?->getRawOriginal('locale') ?? config('app.locale')` + `locale` в `UserFactory` — после этого строгий режим можно включить и в тестах (сейчас N+1 проверяет только `LazyLoadingTest`).

**Вторая находка — исправлена (коммит `20b2ec6`).** Сидинг полного стенда (`SEED_TEST_DATA=true SEED_WITH_MEDIA=true php artisan migrate:fresh --seed`) падал: `DatabaseSeeder` использует `WithoutModelEvents`, а `HasPublicUlid` генерировал ULID в событии `creating` → `SQLSTATE[23502] null value in column "ulid" of relation "posts"`. В PROGRESS это значилось как «флак сидера»: на деле повторный запуск «проходил» потому, что выполнялся **без** `--seed`, то есть вообще без сидинга. ULID теперь ставится в `initializeHasPublicUlid()` — сразу при создании модели, независимо от событий (`creating` остался страховкой); регресс-тест `posts get a ulid even when model events are disabled` проверен на отказ (без фикса падает с тем же NOT NULL violation). Затронуты все 11 моделей с публичным ULID.

**Инцидент и восстановление (2026-11-24).** Первый контейнерный прогон — тот, что был **до** блока `<server>`, — шёл в `local` и по **dev-базе** `larabooru_develop`, и `RefreshDatabase` её очистила (ровно сценарий Д9; хостовая Windows-БД не пострадала). Dev-БД восстановлена полным тестовым стендом: `users=11, posts=50, pools=5, tags=20, comments=55`, `ulid_null_posts=0` (медиа сгенерировано, 78 с). После правки такой прогон невозможен — это подтверждают страж-тест и маркерный эксперимент.

**Повторная проверка после перезапуска Docker (2026-11-24).** Контейнеры пересозданы под текущий `docker-compose.yml` (`MAIL_MAILER=file` вместо жёсткого `log` — С36 подтверждён вживую), страж-тесты 6/6 без `-e`, полный прогон — **610 passed (3072 assertions), 0 падений**.

## Пост-ревью 2026-11-24: Волна 3 — ЗАКРЫТА (4/4)

| Батч | Что сделано | Коммит |
|------|-------------|--------|
| **3.1** Prod-контур (Д8, С27, С33, Н18; попутно Н22, часть С24) | `docker-compose.prod.yml` (app/nginx/horizon/reverb/postgres/redis; наружу только nginx; тома `media`/`public`/`postgres-data`/`redis-data`; healthcheck у всех; `name: larabooru-prod`), `docker/php/entrypoint.sh` (ожидание БД → `migrate --force` → `storage:link` → `optimize` → публикация `public/` в общий том → `exec php-fpm`; миграции только в `app`), стадия `assets` в `Dockerfile` (Node из официального образа + Wayfinder + сборка фронта внутри образа → prod-образ воспроизводим из чистого клона), `ENTRYPOINT`/`CMD`, явный `package:discover`, `.env.production.example`, `docs/deploy.md` | `73448a5` |
| **3.2** Hardening dev-стека (Д7, С28, Н19, Н20; частично С26, С27) | Порты только на loopback; Redis с `--requirepass`/`REDIS_PASSWORD` (без пароля — `NOAUTH`); у Mailpit убраны `MP_SMTP_AUTH_*`; единый якорь `x-app-environment` (horizon/reverb получают те же переменные, что app — раньше письма из очереди уходили другим транспортом); ротация json-логов (`x-logging`); удалены no-op монтирования медиа; healthcheck у app/nginx/horizon/reverb (таймаут horizon 30 с); контейнерные креды БД — `POSTGRES_USER`/`POSTGRES_PASSWORD`, порт БД — `DB_PORT_HOST` | `9e1ed46` |
| **3.3** Прокси, хосты, nginx, PHP (С1, С3, С29–С31, С34, Н21) | `trustProxies` по CIDR вместо `*` + `X-Forwarded-For`/`X-Forwarded-Proto` из nginx, `Host`-валидация, `server_name`/`server_tokens`/заголовки безопасности, `fastcgi`-таймауты и PHP-лимиты | `d405fbf` |
| **3.4** Пиннинг и CI (С24, С39, Н17, С25, С21) | Все образы пиннуются по digest (php/composer/node в Dockerfile; postgres/redis/nginx/mailpit в compose); CI-джоба docker: docker-actions по SHA, SBOM + provenance, smoke-тест образа, скан Trivy (HIGH/CRITICAL, `exit-code 1`), только неизменяемый тег `sha-<sha>`; шаги Setup PHP/Node и `npm run build` из джобы удалены (ассеты собирает стадия `assets`); Dependabot — экосистемы docker и docker-compose; в prod-стадии снимаются сборочные зависимости (git, pkg-config/pkgconf-bin, composer, `-dev`-заголовки) без рискованного `autoremove`; `.dockerignore` исключает dev-артефакты (`inertia-devtools`, `media-library`, `app/mail`, `framework/cache/locks`) | `883322e` |
| **3.5** Уточнение purge (найдено при проверке образа) | `pkgconf-bin` — отдельный пакет с бинарником `/usr/bin/pkgconf`, поэтому `pkgconf`/`pkg-config` в списке purge его не снимали; добавлен явно. В пересобранном образе `pkgconf` и `pkg-config` отсутствуют, `imagick`/`redis`/`pdo_pgsql`/`gd`/`intl`/`zip` на месте | `e345016` |

**Находки при исполнении 3.4:**
- **`pkgconf-bin`:** в Debian бинарник лежит в отдельном пакете — проверка образа показала `/usr/bin/pkgconf` на месте; добавлен в purge. Транзитивные `-dev`-пакеты (`libopenexr-dev`, `x11proto-*`, `autotools-dev`, `dpkg-dev`) остаются — их снимает только полное разделение builder/runtime, а `autoremove` применять нельзя: он снёс бы рантайм-библиотеки делегатов Imagick (например `libheif1` для HEIC).
- **Проверка CI локально невозможна:** изменения в `.github/workflows/tests.yml` (SHA-пиннинг, SBOM, smoke, Trivy) проверены только парсером YAML — фактический прогон будет на следующем push в GitHub. Это известное ограничение, не недоделка.

**Приёмка Волны 3 (2026-11-24):** prod-контур поднимается одной командой — 6/6 сервисов healthy, `/up`, `/health`, `/`, `/build/manifest.json` → 200, миграции и кэши (config/events/routes/views CACHED) применяет entrypoint, `storage:link` создан; все порты dev-стека — только `127.0.0.1`, Redis без пароля отвечает `NOAUTH`; `Host: attacker.test` → **400**, `example.com` и его поддомены → 200; статика отдаётся с `Cache-Control: max-age=2592000`; `nonexistent.php` → 404; PHP в обоих контурах: `display_errors=Off`, `log_errors=On`, `allow_url_fopen=Off`, `cgi.fix_pathinfo=false`, `max_input_vars=3000`, Horizon — `php -d memory_limit=1536M`; prod-образ собирается из чистого клона (ассеты внутри) с пиннутыми digest'ами, `git`/`composer` в рантайме отсутствуют, `imagick`/`redis`/`pdo_pgsql`/`gd`/`intl`/`ffmpeg` — на месте; полный `php artisan test` — **612 passed** (3108 assertions, 0 падений), PHPStan 0, pint 540 файлов, `docker compose config` и оба YAML — валидны.

**Находки при исполнении 3.2:**
- **Хостовый PostgreSQL занял 5433** (второй экземпляр на машине) → контейнерная БД не могла опубликоваться. Порт стал настраиваемым: `DB_PORT_HOST` (локально 5434).
- **healthcheck Horizon падал по таймауту 10 с:** `horizon:status` поднимает приложение целиком, на bind-mount Windows это дольше → таймаут 30 с, интервал/период 60 с (в prod-compose тоже).
- **Контейнерные креды БД нельзя брать из `DB_USERNAME`/`DB_PASSWORD`:** в хостовом `.env` это пользователь локального PostgreSQL → введены `POSTGRES_USER`/`POSTGRES_PASSWORD`; иначе контейнер подключался как `postgres`/`raziel` и `/health` отдавал 503.
- **Инцидент (мой, исправлен):** диагностический `docker run -v <проект> … cp .env.example .env` **перезаписал хостовый `.env`** — потерялись `DB_USERNAME=raziel`/`DB_PASSWORD=masterkey` и драйверы `database`. Восстановлено: креды локального PostgreSQL, `SESSION_DRIVER`/`QUEUE_CONNECTION`/`CACHE_STORE=database`, добавлены `REDIS_PASSWORD` и `DB_PORT_HOST`. **Урок: проект в диагностический контейнер монтировать только `:ro`.**

**Находки при исполнении 3.1 (не из ревью):**
- **Н22 подтвердилось на практике:** `.dockerignore` исключал каталоги `storage/framework/views` и `storage/logs` целиком → `realpath(storage_path('framework/views'))` = `false` → `config('view.compiled')` пуст → сборка стадии `assets` падала с «Please provide a valid cache path». Теперь исключается содержимое каталогов, а сами каталоги создаются явно (Dockerfile + entrypoint).
- **PECL подвёл:** `pecl install imagick redis` ответил «No releases available for package» и сборка упала (в чистом контейнере канал при этом отвечает 200 — сбой плавающий). Расширения переведены на пиннутые исходники GitHub: imagick 3.8.1 и phpredis 6.3.0 (ровно те версии, что были в dev-образе) — это и лечение, и часть С24.
- **Два контура в одном каталоге конфликтуют:** первый `up -d` prod-контура получил имя проекта по каталогу (`laraboorudevelop`), пересоздал dev-контейнеры и создал мусорные тома. Лечение — `name: larabooru-prod` в prod-compose; dev-стек возвращён, dev-БД цела (`users=11, posts=50, pools=5, tags=20`), мусорные тома удалены.
- **`DB_SSLMODE=require` несовместим со встроенным postgres** (TLS не отдаёт) → миграции падали с «server does not support SSL, but SSL was required». Значение сделано настраиваемым, по умолчанию `prefer`; для managed-PG — `require`.

**Смоук 3.1:** `up -d` → 6/6 сервисов healthy; `/up`, `/health`, `/`, `/build/manifest.json` → 200 (статика из общего тома); 54 таблицы (миграции применил entrypoint); `php artisan about` — `production`, Debug OFF, Config/Events/Routes/Views **CACHED**. Проверки: **611 passed** (3076 assertions) в dev-контейнере, PHPStan 0, pint 540 файлов, `docker compose config` — валиден.

**Prod-контур оставлен запущенным** на <http://localhost:8001> (остановить: `docker compose --env-file .env.production -f docker-compose.prod.yml down`). `.env.production` — локальный, в git не попадает.

## Пост-ревью 2026-11-25 (ночь): Волна 4 — ЗАКРЫТА (2/2)

**Состав:** С2, С5, С7, С11, С12, С13, С14, Н5, Н15 (средние «доступ и лимиты»). Коммиты: `586d812` (4.1), `5981646` (4.2a), 4.2b — `1e11772`.

| Батч | Что сделано | Коммит |
|------|-------------|--------|
| **4.1** IP-баны, лимитеры интеракций, `/health` без деталей (С2, С5, С7) | `EnsureIpIsNotBanned` (первым в группах `web` и `api`), `IpBan::activeFor()`, лимитеры `dmail`/`note`/`forum-reply`/`tag-alias`/`tag-implication`/`flag`/`users-search` на web и api, `/health` отдаёт только `ok`/`fail` | `586d812` |
| **4.2a** Потолки веб-поиска и `statement_timeout` (С11) | Правило `MaxSearchTerms`, `SearchPostsRequest` (веб) и `Api/SearchPostsRequest`, `App\Support\Postgres\StatementTimeout`, `config/search.php` | `5981646` |
| **4.2b** Reverb, CORS, Horizon, парольная политика, `author.handle` (С12, С13, С14, Н5, Н15) | `config/reverb.php` (origins, лимиты, rate limiting), `config/cors.php` (новый), гейт Horizon только для `admin`, `App\Support\Security\PasswordPolicy`, `author: {handle, name}` в `CommentPosted`/`ForumReplyPosted` | `1e11772` |

**С2 — IP-баны были декоративными.** `BanIpAction` писал строку в `ip_bans`, админка её показывала, но ни один запрос её не проверял: бан не влиял ни на что. Добавлен `EnsureIpIsNotBanned`, подключённый **первым** в группах `web` и `api` — забаненный адрес отсекается до сессии, CSRF и обращений к БД приложения. Проверка идёт по `$request->ip()` и `expires_at` (`null` — бессрочно, прошедшая дата — истёк); адрес нормализуется так же, как в `BanIpAction` (`strtolower(trim())`, иначе IPv6 в разном регистре не совпадёт). Гость и API-клиент получают 403: JSON для `api/*`/`expectsJson`, страница ошибки для веба, ключ `common.ip_banned_notice`.

**Попутно закрыта дыра в доверии прокси.** При `trustProxies(at: '*')` Symfony брал левое значение `X-Forwarded-For`, то есть присланное клиентом: забаненный адрес проходил с поддельным заголовком (проверено запросом). Теперь доверяем только loopback и приватным сетям Docker (`127.0.0.1`, `::1`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), а nginx перезаписывает `X-Forwarded-For` из `$remote_addr` — вторая линия защиты.

Два осознанных исключения в middleware: **`/health` пропускается** (публичный healthcheck обязан переживать падение БД, иначе мониторинг видит 500 вместо честного 503) и при `QueryException` запрос **пропускается** с предупреждением в лог (fail-open: при недоступной БД приложение и так не работает, а жёсткий отказ превратил бы диагностику в 500 без объяснения).

**С5 — лимитеры интеракций.** `dmail` 60/час, `note` 20/час, `forum-reply` 20/час, `tag-alias` 10/час, `tag-implication` 10/час, `flag` 20/час, `users-search` 120/мин — на web и api. До этого без лимита были жалобы, заметки, DMail, ответы форума, предложения алиасов и импликаций и поиск пользователей.

**С7 — `/health` без разведки.** Маршрут публичный, а отдавал тексты исключений, размер очереди и остаток диска. Теперь наружу только `ok`/`fail` по каждой проверке; детали упавших проверок уходят в `Log::warning`. `/health` исключён и из проверки IP-банов, чтобы падение БД давало 503, а не 500. Живая проверка: бан адреса → 403 через nginx, `/health` при этом 200.

**С11 — потолки поиска.** `MaxSearchTerms` (правило) и `SearchPostsRequest` (веб и API) ограничивают число термов из `config/search.php`, чтобы один запрос с тысячей термов не превращался в гигантский `tsquery`. `App\Support\Postgres\StatementTimeout` выставляет `statement_timeout` на соединении (значение из `config/database.php`), `PostSearchService` применяет его к поисковым запросам — тяжёлый полнотекст обрывается на стороне PostgreSQL, а не держит воркер. Ключ `posts.too_many_terms` (ru/en).

**С12 — Reverb.** `allowed_origins` был `['*']` — WebSocket принимался с любого Origin. Теперь список из `REVERB_ALLOWED_ORIGINS` (по умолчанию `APP_URL`), `max_connections` по умолчанию 1000, `rate_limiting.enabled` по умолчанию `true`; ключи добавлены в `.env.example`.

**С13 — CORS.** Своего конфига не было — действовал wildcard фреймворка на всех путях. Добавлен `config/cors.php`: `paths` = `api/*` + `sanctum/csrf-cookie`, origins из `CORS_ALLOWED_ORIGINS` (по умолчанию `APP_URL`), `supports_credentials => false` (API работает на токенах, куки не нужны).

**С14 — гейт Horizon.** В `local` `/horizon` отдавал 200 любому, включая гостя (подтверждено на стенде). Теперь `Gate::define('viewHorizon')` — только `$user !== null && $user->hasRole('admin')`, без поблажки по окружению. **Поэтому nginx-deny на `/horizon` сознательно не добавлен:** гейт уже закрывает дашборд, а жёсткий deny в прокси сломал бы вход админу.

**Н5 — парольная политика `staging`.** `Password::defaults()` включал строгие правила только в `production`; staging — тот же боевой контур, но оставался без политики. Правила вынесены в `App\Support\Security\PasswordPolicy::for($environment)`: строгие для `production` и `staging`, `null` для остальных.

**Н15 — `author.id` в публичных каналах.** `CommentPosted` и `ForumReplyPosted` уходили в публичные каналы `post.{ulid}` и `forum.topic.{ulid}` с внутренним `author.id` — против ADR-0021 п. 8. Теперь `author: {handle, name}`; `handle` публичный (ADR-0023). Обновлены `types/events.ts`, `types/comment.ts` (`author.id` стал опциональным, добавлен `handle`), `posts/Show.svelte` (живой комментарий берёт `author` из payload), ADR-0021 (п. 10), `docs/props-contract.md`, `TZ_DEVELOPER.md`.

**Приёмка Волны 4:** `636 passed (3227 assertions)`, 0 падений; PHPStan level 7 — 0 ошибок; Pint — 555 файлов; `svelte-check` — 0/0. Новые и расширенные тесты: `IpBanMiddlewareTest` (5), `HealthCheckTest` (4), `RateLimitTest` (8), `SearchLimitsTest` (6), `ExposureAndCorsTest` (5), `BroadcastEventsTest` (9, добавлен тест на `author.handle`).

**Честные оговорки:**
- **Живая проверка С12/С13/С14 не делалась** — только автотесты. Reverb-origins и CORS проверены чтением конфига и тестом на значения, а не запросом с чужого Origin: для этого нужен второй Origin, которого на стенде нет.
- **`statement_timeout` на проде не замерялся** — значение применяется, но реальный тяжёлый запрос, который бы его упёр, не воспроизводился.
- **Лимитеры проверены привязкой к маршрутам и счётчиком**, а не «выжиганием» 60 DMail вживую.
- **`/health` fail-open при `QueryException`** — осознанный компромисс: забаненный адрес с упавшей БД пройдёт. При недоступной БД приложение всё равно не работает, поэтому риск принят.

**Остаток по Волне 4:** push 5 коммитов в `origin/main` и пересборка prod-образа (иначе `:8001` продолжает работать на коде до Волны 4). Кодовых хвостов нет — рабочее дерево после коммита этого файла чистое.

## Пост-ревью 2026-11-25 (утро): Волна 5 — ЗАКРЫТА (2/2)

**Состав:** С16, С17, С18, С32, С38, Н8, Н9 (средние «медиа и очереди»). Коммиты: `f7c6bd1` (5.1), `b761e67` (5.2).

| Батч | Что сделано | Коммит |
|------|-------------|--------|
| **5.1** Лимиты Imagick, кадры, EXIF (С16, С17, Н9) | `docker/php/imagemagick-policy.xml` (+`COPY` в `Dockerfile`), `ImageFileRule` без декодирования в запросе, `extractFrames` — одно чтение Imagick, `strip => true`, чистка конверсий в `ProcessUploadedPostJob` | `f7c6bd1` |
| **5.2** Видео, очереди, перегенерация, pg_trgm (С18, С32, Н8, С38) | `VideoProbe` + лимиты 900 с / 4096 px, `Timeout(1800)` и согласованные таймауты, `retry_after` 1860, переписан `RegeneratePreviewsJob` + команда `media:regenerate-previews`, `pg_trgm` только в миграции | `b761e67` |

**С16 — «бомба» декодировалась в HTTP-запросе.** `ImageFileRule` вызывал `decodePath()->width()`, то есть FPM-воркер полностью декодировал файл до ответа. Теперь правило читает только заголовок (`getimagesize`) и проверяет потолок стороны (`MEDIA_MAX_DIMENSION=16384`); глубокое декодирование ушло в `ProcessUploadedPostJob`.

**Новая находка при проверке образа:** Debian уже кладёт `/etc/ImageMagick-6/policy.xml` с лимитами (`memory 256MiB`, `map 512MiB`, `area 128MP`, `width/height 16KP`, `disk 1GiB`) — то есть по ресурсам «класс ImageTragick» закрыт. **Но опасные кодеры в нём закомментированы:** MVG/MSL/PS/PDF/XPS разрешены. Свой `policy.xml` повторяет лимиты и добавляет запрет векторных и сетевых кодеров плюс `path "@*"` (indirect read).

**С17 — 60 декодирований одного файла.** `extractFrames()` на каждый кадр заново вызывал `decodePath()`. Теперь файл читается один раз `Imagick`, кадры берутся из последовательности (`setIteratorIndex` + `getImage`), а число кадров ограничено `config('media.frames.max')` (`MEDIA_MAX_FRAMES=60`).

**Н9 — EXIF/GPS в производных.** Решение владельца 2026-11-25: чистим производные, оригиналы не трогаем. `strip => true` в `config/intervention-image.php` (кадры, анимированный sample), плюс точечная чистка конверсий `preview`/`sample` в `ProcessUploadedPostJob` (Media Library генерирует их собственным генератором и про `strip` не знает). Заодно `media-library.image_driver` по умолчанию `imagick` вместо `gd` — расхождение с ADR-0006.

**С18 — лимиты видео.** `VideoProbe` (ffprobe, только заголовок) даёт валидации длительность и разрешение: `VideoFileRule` отбивает файл 422, `VideoService::process()` бросает `VideoLimitExceededException` до ffmpeg (страховка для API и прямого dispatch). Лимиты: **900 с и 4096 px**; `ProcessUploadedVideoJob` — `#[Timeout(1800)]`, `horizon.supervisor-video.timeout` и `laravel-ffmpeg.timeout` сведены к 1800.

**С32 — `retry_after`.** Было 90 при `horizon.timeout=3600`: Redis возвращал задачу в очередь, пока она ещё шла. Дефолт `REDIS_QUEUE_RETRY_AFTER=1860`, тест проверяет, что значение больше любого таймаута Horizon и что цепочка `ffmpeg ≤ job ≤ supervisor` согласована.

**Н8 — `RegeneratePreviewsJob`.** Удалял `post_files` до успеха, не имел `failed()`, обрабатывал видео как изображение и нигде не диспатчился. Теперь: копия оригинала → синхронный прогон обычного processing-job (он upsert'ит `post_files` по `(post_id, type)`) → чистка осиротевших файлов и лишних кадров **только после успеха**, ветка видео, `failed()`, `finally` для temp. Добавлена команда `php artisan media:regenerate-previews {ulid}` — точка входа без UI.

**С38 — `pg_trgm`.** Создавалась и init-скриптом postgres, и миграцией поиска. Оставлен один источник — миграция (`CREATE EXTENSION IF NOT EXISTS pg_trgm`), в init-скрипте только пояснение и требование к prod-правам.

**Приёмка Волны 5:** **649 passed (3261 assertions)**, 0 падений; PHPStan level 7 — 0 ошибок; Pint — 562 файла. Новые тесты: `ImageValidationTest` (3), `VideoLimitsTest` (4), `RegeneratePreviewsTest` (2), `QueueConfigTest` (2), плюс `ImageServiceTest` +1 (лимит кадров) и `ProcessUploadedJobTest` +1 (EXIF).

**Честные оговорки:**
- **`policy.xml` проверен после пересборки dev-образа:** `identify -list policy` показывает наши лимиты (`time 120`, `memory 256MiB`, `area 128MP`, `16KP`), а `convert` на PS и MVG отбивается «not allowed by the security policy». Prod-образ пока старый — его нужно пересобрать.
- **EXIF проверен на конверсиях `preview`/`sample`**, не на кадрах анимации: у кадров вызов `stripImage()` есть, но отдельного теста на EXIF в WebP-кадре нет.
- **Перегенерация — не полная транзакционная подмена:** при падении `post_files` остаются прежними и файлы не удаляются, но строки `media` к этому моменту уже пересоздаются. Serving идёт по `post_files`, поэтому пользователь не видит регрессии.
- **`retry_after` 1860 — компромисс:** транскод до 1800 с занимает слот `video` почти целиком; для нескольких воркеров стоит пересмотреть.

## Dev-Фаза 11 «E2E/нагрузка» — начата (2026-11-25, вечер)

**Закрыто из чек-листа:**
- **`tsc --noEmit`** — 0 ошибок. Добавлен в проверки: `npm run tsc`, `make tsc`, шаг CI и `composer ci:check`.
- **Покрытие backend — 91.3%** при пороге 80%: `XDEBUG_MODE=coverage php artisan test --coverage --min=80` — 663 passed, exit 0.
- **Нагрузка k6** — оба сценария запущены (результаты ниже).
- **OWASP ZAP baseline** — выполнен, 0 FAIL (детали ниже).
- **E2E** — 5 сценариев зелёные, realtime остаётся открытым (WS/подписки работают, доставка событий — нет).

**Каркас E2E (Playwright):** `@playwright/test` + Chromium, `playwright.config.ts`, хелперы `tests/e2e/support/actions.ts`, фикстуры (PNG/GIF/MP4), 7 сценариев по чек-листу. Итог прогона: **5 passed, 2 skipped, 0 failed** (1,5 мин):
- ✅ `posts-flow` — регистрация → загрузка → голос (вторым пользователем) → комментарий;
- ✅ `moderation` — жалоба → разрешение админом (очередь `/admin/flagged`);
- ✅ `dmails` — отправка → получение (список обновляем перезагрузкой, см. ниже);
- ✅ `media` (GIF) — загрузка → кадры анимации в `post_frames` и в detail-ответе;
- ✅ `media` (видео) — загрузка → постер `previews/...-preview.jpg` на `<video>`;
- ⏭ `passkeys` — skipped по ADR-0012;
- ⏭ `realtime` — `test.fixme`. **Что сделано:** найден и исправлен дефект `allowed_origins` — Reverb сравнивает `parse_url(Origin, PHP_URL_HOST)` через `Str::is()`, а туда с Волны 4 попадал полный `APP_URL` (`http://localhost:8000`), поэтому сервер отклонял **любое** подключение (pusher `4009 Origin not allowed`). Теперь в конфиге хосты (по умолчанию — host из `APP_URL`), это закреплено тестом `ExposureAndCorsTest`. **Результат:** WS-соединение устанавливается (`connection_established`), подписка на `post.{ulid}` подтверждается (`subscription_succeeded`). **Остаток:** события в подписчика не доходят — broadcast в Reverb возвращает 2xx (проверено и через очередь, и синхронно), но кадры событий клиенту не приходят. Нужен разбор внутри Reverb (HTTP API `/apps/{id}/events` → fan-out).

**Нагрузка k6 (выполнена):** `tests/load/list-posts.js` — на dev-стенде **100 RPS не выдерживаются**: `p95 = 56,6 с`, `60%` запросов с ошибкой (FPM на Windows-bind-mount, каждый запрос 36+ с, до 300 VU). Скрипт корректен, целевые 100 RPS требуют prod-контур/хостинг. `tests/load/ws-connections.js` — **50 WS-соединений установлены** (`ws_sessions: 50`, `ws_connecting avg 1.34 s`, 100 сообщений получено). Запуск: образ `grafana/k6` в сети `laraboorudevelop_default`.

**OWASP ZAP baseline (выполнен):** `0 FAIL / 10 WARN / 58 PASS`. По результату добавлены security-заголовки статике в `docker/nginx/default.conf` (`X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` — их ставил только Laravel), после чего WARN 11 → 10, PASS 57 → 58. Остальные предупреждения — ожидаемые: `XSRF-TOKEN` без HttpOnly (читается JS — штатно), SRI для собственных бандлов не нужен, COEP не требуется, `script-src 'unsafe-inline'` только в local (Vite HMR), CSP/Permissions-Policy отсутствуют у 404-страницы nginx.

**Приёмка (backend после правок фазы):** полный прогон — **664 passed (3312 assertions), 0 падений** (919 с); покрытие **91.3%** (`--min=80`); `tsc --noEmit` — 0; `svelte-check` — 0/0; `vp check` — 0 (53 файла формат, 276 линт); Pint — чисто по изменённым файлам.

**Найдено и исправлено E2E-прогоном (реальные дефекты, не из ревью):**
1. **`GET /api/v1/posts?tags=…` всегда отдавал пустой список** — массив биндился в `?::text[]` напрямую (PDO не умеет массивы, PostgreSQL получал литерал «Array»). Теперь `TextArray::literal()`; регресс-тест `the post list can be filtered by tags` (семантика `&&` — any-of).
2. **Форма комментария на странице поста не работала** — `CommentForm` получал `postId={0}`, а маршрут — `/posts/{post:ulid}/comments`: POST уходил на `/posts/0/comments` → 404. Теперь `postUlid={post.ulid}`, проп переименован и типизирован.
3. **DMail real-time не был подключён** — `DmailReceived` вещается в приватный `user.{id}` (ADR-0021), но «Входящие» его не слушали: добавлена подписка + `router.reload({only: [...]})` (проверить вживую не удалось из-за Reverb, см. `realtime`).
4. **Лимит регистрации 3/час был жёстко зашит** в `FortifyServiceProvider` — вынесен в `config/security.php` (`SECURITY_REGISTER_PER_HOUR`, `SECURITY_PASSWORD_EMAIL_PER_HOUR`; дефолты прежние). `AuthRateLimitTest` пинит боевые 3/час, чтобы локальный `.env` не влиял на тесты.
5. **В dev-compose не передавались `REVERB_APP_ID/KEY/SECRET`** — сервер Reverb стартовал без приложения и не принимал подключения. Добавлены в `x-app-environment` (в prod-контуре они уже приходили из `env_file: .env.production`).
6. **`npm run build` собирал фронт с прод-настройками Reverb**: Vite в режиме `production` подхватывает локальный `.env.production` (`prod-local-key`, порт 443). Добавлена сборка для стенда — `npm run build:local` (`vp build --mode dev`).
7. **Медиа не отдавалось (`/media/*` → 404)**: файлы пишет Horizon от root с `0600/0700`, php-fpm под `www-data` их не читает. В диск `media` добавлены `permissions => 0644/0755`; существующие файлы поправлены `chmod`. (Отдельный остаток: у одного видео `preview.jpg` всё ещё 404 при читаемом файле — требует отдельного разбора.)

**Среда прогона (почему E2E медленный):** стенд на Windows-bind-mount отдаёт страницу за 1–7 с (иногда 15+); для прогона использовались **локальные** `docker-compose.override.yml` (Xdebug off) и `docker/php/conf.d/e2e-opcache.ini` (`opcache.validate_timestamps=0`) — они в `.gitignore` и не коммитятся. В dev-образе `xdebug.mode=develop,debug,coverage` — на время E2E его стоит выключать.

**Честные оговорки:** real-time не доведён до доставки событий (WS и подписки работают, broadcast 2xx, но fan-out не доходит — открытый вопрос внутри Reverb); DMail проверен доставкой, а не событием в реальном времени; k6 в dev-контуре показывает предел стенда, а не приложения (100 RPS — цель для prod-контура); ZAP — baseline без аутентификации (гостевые страницы), 0 FAIL; у видео проверяется наличие постера в DOM, а не его HTTP-доступность (см. п. 7). Пункты чек-листа отмечены в `docs/dev-phase-11.md`.

## Пост-ревью 2026-11-25 (день): Волна 6.1 — ЗАКРЫТА (1/4 батча)

**Состав:** Н10, Н11, Н12, Н14, С15 (фронт-гигиена). Коммит `a1e2abd`.

| Замечание | Что сделано |
|---|---|
| **Н11** | `{@html link.label}` убран с фронта: `PaginationProps` декодирует HTML-сущности Laravel на сервере (`&laquo; Previous` → «…»), `PaginationLinks.svelte` рендерит метку обычным текстом. Raw-HTML-стока на фронте больше нет (этот был единственным). |
| **Н12** | `tsconfig.json`: `noImplicitAny: true` — было `false`, что перекрывало `strict`. `vite.config.ts`: `resources/js/components/ui/*` возвращены в **линт** (266 файлов, 0 предупреждений); из **форматирования** оставлены исключены — по плану (§7) массовый рефакторинг примитивов не делаем. |
| **Н14** | `UserPicker.svelte`: проверка `response.ok` + `catch` — ответ 419/500 больше не даёт необработанного reject (`response.json()` на HTML-странице ошибки). |
| **Н10** | Cookie `appearance`/`color_scheme` проверяются по allowlist из нового `config/appearance.php` (значения совпадают с `types/ui.ts`), поэтому произвольная строка из cookie не попадает в `data-theme`/`class` (тест с инъекцией `dark" onload="alert(1)`); cookie-массив (`?appearance[]=dark`) больше не приводится к строке, а даёт дефолт; `SidebarProvider`/`theme.svelte.ts` пишут cookie с `SameSite=Lax` и `Secure` по https. |
| **С15** | `ip_hash` и `session_hash` — `hash_hmac('sha256', …, app.key)` вместо конкатенации/голого sha256 (по хэшу нельзя перебором подтвердить IP или id сессии); внешняя аналитика: `integrity` (SRI + `crossorigin`) и `allowed_hosts` добавлены в Inertia-prop, `AppLayout` сверяет `URL.host` с allowlist и не подключает скрипт с чужого хоста. |

**Приёмка 6.1:** полный прогон в контейнере — **651 passed (3275 assertions), 0 падений** (1404 с); PHPStan level 7 — 0; `pint --test` — 563 файла; `svelte-check` — 0/0; `vp check` — 0 ошибок (43 файла формат, 266 линт); `npm run build` — exit 0; `app:check-translations` — 274 ключа в ru и en.
Новые тесты: `AppearanceThemeTest` +2 («вне allowlist» и «cookie-массив»), `ExternalAnalyticsTest` расширен (`integrity`, `allowed_hosts`), `AnalyticsTest` — проверка HMAC-схемы. Контракт props обновлён (`docs/props-contract.md`, глобальный `analytics`).

**Найдено и исправлено вне батча — регрессия Волны 5: лимит `time` в `policy.xml` (коммит `c7aced9`).**
Полный прогон тестов дважды обрывался фаталом `php: time limit exceeded @ fatal/cache.c/GetImagePixelCache` без итоговой строки. Причина: ImageMagick считает resource `time` как **накопленное время жизни процесса**, а не одной операции — пробник в контейнере (операция → 130 с простоя → мгновенная операция) воспроизвёл фатал на второй операции. В CLI это «лимит на команду», но FPM-воркер, Horizon-воркер, `artisan test` и сидеры — долгоживущие: после 120 с жизни процесса любая работа с картинками убивала процесс (для Horizon это падение задач с превью). Лимит `time` убран; `memory`/`map`/`area`/`width`/`height`/`disk` и запреты кодеров (MVG/MSL/PS/PDF/XPS, URL, `@`) остались, таймауты — на стороне приложения. Dev-образ пересобран, `identify -list policy` без `time`; после фикса прогон зелёный.

**Честные оговорки:**
- **SRI и allowlist по умолчанию неактивны:** `ANALYTICS_EXTERNAL_INTEGRITY` и `ANALYTICS_EXTERNAL_ALLOWED_HOSTS` пусты → скрипт подключается без SRI, хост не проверяется (обратная совместимость). Значения задаёт оператор при включении внешней аналитики; ключи добавлены в `.env.example` и `.env.production.example`.
- **JS-ветка не покрыта автотестами** (в проекте нет JS-раннера): проверка `allowed_hosts`/`integrity` в `AppLayout` проверена чтением и SSR-сборкой (`npm run build`).
- **`sidebar_state`** валидируется как boolean-сравнение в `HandleInertiaRequests` (не allowlist) — на сервер попадает только `true`/`false`.
- **`policy.xml` проверен в dev-образе**; prod-образ не пересобирался (он и так отстаёт от кода — см. «В работе»).

**Осталось по Волне 6:** 6.3 (Н23, Н13, С22; С37 и Н22 закрыты раньше; туда же — обновление `web-auth/webauthn-lib` по находке `composer audit`), 6.4 (Н7, С20, остатки С24/Н18).

## Пост-ревью 2026-11-25 (день, продолжение): Волна 6.2 — ЗАКРЫТА (2/4 батча)

**Состав:** Н1, Н3, Н6, Н16, Н25 (мелкие дефекты). Коммит `b1f24ea`.

| Замечание | Что сделано |
|---|---|
| **Н1** | `%` и `_` — wildcard'ы LIKE. API-поиск художников подставлял их в ILIKE как есть, поэтому `q=al_ce` работал шаблоном и находил «alice», тогда как веб-поиск эти символы вырезал. Добавлен `App\Support\Search\SearchTerm` (trim + вырезание `%`/`_`, не-скаляры → пустой терм) и применён в API и в трёх веб-контроллерах — четыре копии одной строки заменены одним хелпером. |
| **Н3** | API-ответ в форум писал `user_id`, а в `forum_posts` есть только `creator_id` → mass-assignment молча выбрасывал поле, и автор ответа терялся (`creator_id = null`, `creator_name = null`). Теперь `creator_id`, автор кладётся в `setRelation('creator', …)`, поэтому `creator_name` в ответе заполнен без лишнего запроса. |
| **Н6** | Комментарий в `EnsureApiAbility` переписан: `tokenCan()` возвращает `true` при сессионной аутентификации (там `currentAccessToken()` = `null`), поэтому замена на `currentAccessToken()->can()` — не «фикс», а 500 у сессионных запросов; остаточный риск при включении `statefulApi()` отнесён к Н7 (батч 6.4). |
| **Н16** | `composer.json`: `"php": "^8.4"` (CI и Dockerfile уже на 8.4), из `allow-plugins` убран инертный `php-http/discovery`; `composer.lock` пересобран (`composer update --lock`), `composer validate` — valid. |
| **Н25** | `make npm-dev` больше не запускает второй Vite в контейнере (`exec vite npm run dev` падал на занятом 5173), а поднимает сервис `vite`: `docker compose up -d vite`. |

**Приёмка 6.2:** полный прогон в контейнере — **654 passed (3287 assertions), 0 падений** (1354 с); PHPStan level 7 — 0; `pint --test` — 565 файлов. Фронтенд не менялся, поэтому `svelte-check`/`vp check`/`npm run build` остаются в состоянии 6.1 (0/0, 0, exit 0).
Новые тесты: `Tests\Unit\SearchTermTest` (2 — вырезание wildcard'ов/trim и не-скалярные значения), `ArtistsApiTest` +1 (`al_ce` не трактуется как шаблон), `ForumReplyApiTest` — автор в БД и в ответе.

**Находка вне батча:** `composer audit` — **6 advisories в `web-auth/webauthn-lib`** (affected `<5.3.13`, опубликованы 2026-11-17). Пакет транзитивный для каркаса Passkeys (ADR-0012: Passkeys выключены, эндпоинтов нет), поэтому практического вектора сейчас нет; кандидат на `composer update web-auth/webauthn-lib` вместе с Н13 в батче 6.3.

**Операционный урок (для будущих прогонов):** прерванный `php artisan test` оставляет **дочерние процессы `pest`** (`vendor/pestphp/pest/bin/pest`), и они продолжают работать по тестовой БД. Три таких «сироты» после прерывания сессии испортили `larabooru_develop_test`: следующий прогон падал на `drop table … cascade` из-за чужих блокировок. Лечение: останавливать по матчу `pest`/`phpunit`, а не только `artisan`; тестовая БД пересоздана (`DROP/CREATE DATABASE larabooru_develop_test`), dev-БД не тронута.

**Честные оговорки:**
- Полный прогон после добавления `SearchTermTest` и гарда на не-скаляры запускался заново (с нуля), чтобы приёмка соответствовала финальному состоянию.
- Н1/Н3 — дефекты API-слоя, проверены фича-тестами; веб-поиск художников и `users/search` покрыты прежними тестами (поведение не менялось: та же строка вынесена в хелпер).
- `webauthn-lib` намеренно не обновлялся в этом батче — это зависимость, а не дефект из ревью; вынесена в 6.3 вместе с Н13.

## Пост-ревью 2026-11-25 (вечер): Волна 6.3 — ЗАКРЫТА (3/4 батча)

**Состав:** Н23, Н13, С22 + находка `composer audit` (`web-auth/webauthn-lib`). Коммит `7a1e7c1`.

| Замечание | Что сделано |
|---|---|
| **Н23** | В `.env.example` добавлены 9 ключей, которые читает конфиг проекта, но которых в примере не было: `ANALYTICS_DASHBOARD_DAYS`/`_MAX_DAYS`, `SEARCH_MAX_QUERY_LENGTH`/`SEARCH_MAX_TAGS` (новый блок «Поиск»), `MEDIA_MAX_IMAGE_KB`/`_VIDEO_KB`/`MEDIA_TMP_TTL_HOURS`, `DB_STATEMENT_TIMEOUT_MS`, `PASSKEYS_USER_HANDLE_SECRET`. Добавлен **страж-тест** `every env key of the project configs is documented in .env.example` (8 файлов проекта: `analytics/api/appearance/media/moderation/performance/search/security`) — расхождение теперь ловится тестом. Сверка: локальный `.env` (110 ключей) — подмножество примера (132), «скрытых» переменных нет. Расхождений с ТЗ по драйверам и таймзоне нет: таймзона задана в `config/app.php` (`Europe/Moscow`), `APP_TIMEZONE` не используется; драйверы host/container различаются осознанно (compose → redis, Волна 3.2). |
| **Н13** | `@laravel/passkeys` убран из `package.json`/`package-lock.json` — импортов в JS нет; PHP-каркас Passkeys остаётся по ADR-0012. Из lock ушли только он и `@simplewebauthn/browser`, прочие версии не менялись. |
| **С22** | Новый `App\Support\Errors\ErrorText::sanitize()`: абсолютные пути (`/var/www/html/...`, `D:\...`) заменяются на `…/имя-файла`, URL и обычный текст не задеваются, длина ограничена 2000. Применён в `JobFailureReporter` (пишет `job_tasks.error_message`, отправляет `JobFailed` и уведомление админам) и в `MassEditTagsJob::failed()` (раньше писал `getMessage()` как есть). |
| **Находка → исправлено** | `composer update web-auth/webauthn-lib --with-dependencies`: 5.3.12 → **5.3.17** (закрывает 6 advisories), попутно patch-обновления `symfony/*`, `webmozart/assert`, `paragonie/constant_time_encoding`. `composer audit` — чисто. **`npm audit` теперь 0** (историческая запись о 12 high на текущем lock не воспроизводится). |

**Приёмка 6.3:** полный прогон в контейнере — **660 passed (3296 assertions), 0 падений** (1344 с); PHPStan level 7 — 0; `pint --test` — 567 файлов; `svelte-check` — 0/0; `vp check` — 0 (43 файла формат, 266 линт); `npm run build` — exit 0; `composer validate` — valid; `composer audit` — чисто; `npm audit` — 0.
Новые тесты: `Tests\Unit\ErrorTextTest` (4), `JobFailureReporterTest` +1 (маскировка пути), `EnvExampleTest` +1 (страж ключей env).

**Честные оговорки:**
- Страж Н23 покрывает 8 файлов конфигов **проекта**; дефолты фреймворка и вендоров (`SESSION_*`, `REDIS_*`, `SENTRY_*`, `AWS_*`, `LOG_*` — 163 ключа) в примере сознательно не документируются: это шум, их значения по умолчанию заданы в конфигах.
- `PASSKEYS_USER_HANDLE_SECRET` добавлен пустым (fallback — `APP_KEY`): пока Passkeys выключены (ADR-0012), значение не нужно; менять при включении.
- Маскировка путей эвристическая (два регэкспа): путь без слэшей или внутри кавычек может остаться; проверено на типовых сообщениях PHP/Imagick/FFMpeg и на URL (не задеваются).
- `webauthn-lib` обновлён патч-версией; Passkeys-эндпоинтов нет, но полный прогон всё равно выполнен (660 passed).

## Пост-ревью 2026-11-25 (вечер, продолжение): Волна 6.4 — ЗАКРЫТА. **Волна 6 закрыта целиком (4/4)**

**Состав:** Н7, С20 + осознанные решения по остаткам С24/Н18. Коммит `e63e61b`.

| Замечание | Что сделано |
|---|---|
| **Н7** | `EnsureApiAbility` стал **fail-closed**: запрос без токена доступа получает 403 `Token abilities are required…`. Раньше middleware полагался на `tokenCan()`, который без токена возвращает `true` (сессионная аутентификация) — при включении `statefulApi()` сессионный пользователь прошёл бы любую `ability:*`. Сейчас stateful выключен, ветка недостижима, поэтому поведение не меняется; добавлен **страж-тест**: `bootstrap/app.php` не должен содержать `statefulApi()` (если включат — тест упадёт и заставит пересмотреть middleware). Комментарий в коде объясняет, почему «очевидный» переход на `currentAccessToken()->can()` ломает сессионные запросы. |
| **С20** | Заготовка S3 приведена в безопасное состояние: диск объявлен `visibility => private`, публичный `'url' => env('AWS_URL')` убран из `config/filesystems.php` (постоянная ссылка обошла бы проверку доступа `/media/{path}`), `S3MediaStorage::url()` отдаёт подписанную ссылку на 60 минут. Диск не забинжен — поведение не меняется; тест проверяет приватность конфига. Реальная реализация — при подключении S3. |
| **С24-остаток / Н18-остаток** | Сознательно отложены (план §7): полное разделение builder/runtime снимает транзитивные `-dev`-пакеты, но требует пересборки образа и проверки делегатов Imagick; `opcache.preload`/JIT — оптимизация, эффект зависит от железа. Риск выше выгоды на текущем этапе. |

**Приёмка 6.4:** полный прогон в контейнере — **663 passed (3301 assertions), 0 падений** (1291 с); PHPStan level 7 — 0; `pint --test` — 567 файлов. Фронтенд не менялся.
Новые тесты: `ApiAuthHardeningTest` +2 (fail-closed без токена; `statefulApi()` не включён), `MediaConfigTest` +1 (приватный s3-диск без публичного `url`).

**Честные оговорки:**
- Ветка fail-closed в `EnsureApiAbility` сейчас **недостижима по HTTP** (stateful выключен), поэтому проверена прямым вызовом middleware, а не запросом; страж-тест ловит включение `statefulApi()`.
- `S3MediaStorage` остаётся заготовкой: `temporaryUrl` проверен типом/статикой, но не живьём — диск не забинжен, а драйвер `league/flysystem-aws-s3-v3` в зависимости не установлен.
- С24/Н18 закрыты **решением**, а не кодом — записано в план §7, чтобы при пересмотре не искать заново.

**Волна 6 закрыта целиком.** Итог по ревью: все **16 важных** и **38 средних** замечаний закрыты, все **20 несрочных** — закрыты либо сознательно отложены с обоснованием (С20, С24-остаток, Н18-остаток).

## 2026-11-25 (вечер): prod-образ пересобран, смоук пройден

**Зачем:** образ `larabooru-prod:local` был собран до Волны 4 — на :8001 работал старый код (`/health` отдавал `free_mb`/`queue.size`, не было фиксов Волн 4–6.4). Образ пересобран из текущего `main`, контур пересоздан (`docker compose --env-file .env.production -f docker-compose.prod.yml build app && … up -d`).

**Находка при смоуке (исправлено, коммит `45c0e3f`):** в prod-образе оставался **composer** (`/usr/bin/composer`), хотя Волна 3.4 заявляла удаление сборочных инструментов: purge в Dockerfile делал `rm -f /usr/local/bin/composer`, а бинарник ставится в base-стадии как `/usr/bin/composer`. Удаление перенесено в конец prod-стадии (после `composer install`/`dump-autoload`) и снимает оба пути плюс `COMPOSER_HOME`. После пересборки: `command -v composer` → пусто, `php artisan about` → `Composer Version ... -`.

**Смоук (prod, :8001, 6/6 сервисов healthy):**

| Проверка | Результат |
|---|---|
| `/up`, `/`, `/build/manifest.json` | 200 |
| `/health` | 200, только `ok`/`fail` — без `free_mb`/`min_free_mb`/`queue.size` (С7) |
| `/login` → POST (`raziel@example.com`) → `/dashboard` | 200 → 302 `/dashboard` → 200 с сессией |
| `/docs` гостем / админом | 302 → `/login` / 200 (только админ, как задумано) |
| `/horizon` гостем | 403 (С14) |
| `/media/nosuch.png` | 404 — не 500 и не публичная выдача (Д1/С19) |
| `Host: attacker.test` | 400 (С3) |
| Заголовки безопасности | `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `CSP`, `Permissions-Policy` — все на месте |
| CORS (С13) | `api/*` + `sanctum/csrf-cookie`, origin = `APP_URL`, `supports_credentials` false |
| Reverb (С12) | `allowed_origins` = `APP_URL` (не `*`), `max_connections` 1000, rate limiting on |
| `policy.xml` | лимита `time` нет (фикс регрессии Волны 5), кодеры MSL/MVG/PS/PDF заблокированы |
| Сборочные инструменты | `git` и `composer` отсутствуют; `bootstrap/cache` — config/events/packages/routes/services |
| `artisan about` | production, Debug OFF, PHP 8.4.28, TZ Europe/Moscow |

**Честные оговорки:** смоук — HTTP/конфиг-уровень. Реальная отправка письма (SMTP нет — локально `MAIL_MAILER=log/file`), транскод видео через очередь и WebSocket-подписка вживую не проверялись (для WS нужен второй клиент). Порт :8001 слушает localhost; внешний TLS/домен — Фаза 12 (нужен хостинг).

## 2026-11-24 (продолжение): починка входа и демо-аккаунтов

**Симптом от владельца:** на prod-стенде <http://localhost:8001> «авторизация сломана, не работает кнопка для авторизации».

**Причина 1 — куки сессии с флагом `Secure` поверх http.** Шаблон `.env.production.example` ставит `SESSION_SECURE_COOKIE=true` (верно для боя за TLS), а локальный стенд открыт по `http://` → браузер **не сохраняет** `XSRF-TOKEN` и сессию → POST `/login` отбивается по CSRF, кнопка «ничего не делает». Лечение: в локальном `.env.production` — `false`; в `docs/deploy.md` добавлена строка в troubleshooting.

**Причина 2 — в prod-БД не было ни одного пользователя** (`users=0`): миграции применяет entrypoint, но аккаунтов prod-контур не заводит по замыслу. Заодно вскрылся изъян моего runbook: он предлагал `php artisan tinker`, а `laravel/tinker` и `fakerphp/faker` — dev-зависимости, которых в prod-образе нет (`TestDataSeeder` падает на `undefined function fake()`). Добавлен `AdminUserSeeder` (env `ADMIN_EMAIL`/`ADMIN_PASSWORD`/`ADMIN_NAME`, идемпотентен, без faker) + тест; runbook исправлен. **Важно:** autoload в образе зафиксирован (`composer dump-autoload --classmap-authoritative`), поэтому новый сидер требует **пересбора образа** — копирование файла в работающий контейнер не помогает.

**Регрессия (моя), найденная при этой проверке:** восстановление стенда 2026-11-24 шло через `migrate:fresh --seed`, а курируемые герои (`raziel@example.com` … `catherine@example.com`) в прошлых сессиях создавались **вручную** в контейнере (см. запись 2026-11-21) → сидер их не воспроизводил, и в dev-БД остались только случайные fake-пользователи. Добавлен `DemoUsersSeeder` (6 героев с ролями, пароль `password`, без faker) + вызов из `DatabaseSeeder` под `SEED_TEST_DATA=true` + тест. Стенд восстановлен, вход проверен curl: `raziel@example.com` → 302 → `/dashboard` → 200, `/profile` → 200.

**Мелочь для будущих SQL-проверок:** роли хранятся по морф-карте — в `model_has_roles.model_type` лежит `users`, а не FQCN `App\Models\User`; запрос с FQCN даёт ложное «без роли».

**Состояние входов:** dev <http://localhost:8000> — `test@example.com` (admin, `SEED_TEST_DATA`) и 6 героев, пароль `password`; prod <http://localhost:8001> — `raziel@example.com` (admin, создан `AdminUserSeeder`), пароль `password`.

## Итог дня 2026-11-22 (коротко)

| Что | Результат |
|-----|-----------|
| **AI-Фаза 7, батч E — локализация auth и настроек** | **закрыт, фаза 7 закрыта (22/22)**: `lang/{ru,en}/auth.php` (≈70 ключей на локаль), все 7 страниц `auth/*` на `$t('auth.*')`, заголовки страниц — ключи, переводимые в `AuthLayout`; локализованы `settings/{Profile,Security,Appearance}`, `DeleteUser`, `layouts/settings/Layout`, хлебные крошки (`Breadcrumbs` переводит `item.title`) |
| **Ловушка, найденная тестом** | наш `lang/{locale}/auth.php` **полностью заменяет** стандартный файл Laravel → пропал `auth.failed`; вернули штатные `failed`/`password`/`throttle` в оба файла (`LocalizationTest` снова зелёный) |
| **AI-Фаза 8, батч A — заготовки Actions/Services** | **сделано** (2026-11-22): 10 заготовок с `TODO` — `Posts/{CreatePostAction, UpdatePostTagsAction}`, `Tags/MassEditTagsAction`, `Moderation/{ResolveFlagAction, BanUserAction, BanIpAction}`, `Artists/MergeArtistsAction`, `Services/Tags/TagResolverService`, `Services/Notes/GeometryService`, `Services/Artists/UrlNormalizerService`. Псевдокод (8 файлов): `Tags/{TagResolverService, UpdatePostTagsAction, MassEditTagsAction}`, `Notes/GeometryService`, `Moderation/{ResolveFlagAction, BanUserAction, BanIpAction}`, `Artists/MergeArtistsAction`. Чек-лист Фазы 8 сверен с кодом, остаток выписан в `docs/ai-phase-08.md` |
| **AI-Фаза 8, остаток закрыт** | **сделано** (2026-11-22): `ArtistController` create/store/destroy + страница `artists/Create.svelte`; удаление темы и ответа форума (кнопки с диалогом, права `forum.moderate`); `PoolPostController::reorder` (+`ReorderPoolPostsRequest`); `NoteController::versions` (+`NoteVersionResource`); `AdminJobController::show` + страница `admin/jobs/Show.svelte`. Осталось только dev-часть: API записи, drag&drop, retry/cancel задач, нормализация ссылок художника. Тесты `Phase8EndpointsTest` (8) |
| **Real-time 5.4 — закрыт полностью** | **сделано** (2026-11-22): подписка `user.{id}.jobs` на странице загрузки (`posts/Create.svelte`, `useEcho` + тост `common.job_progress_toast`); чек-лист `dev-phase-05.md` приведён в соответствие — 3 «устаревших» пункта отмечены закрытыми (post, forum.topic, moderation.queue работали с 19–21 ноября). **Фаза 5 разработчика закрыта целиком (29/29)**. Событие `JobProgressUpdated` ждёт продюсера из Фазы 6 |
| **Фаза 6 (передана агенту): голосование** | **сделано** (2026-11-22): `VotePostAction` (свой пост/повторный/неактивный → 422, гонка через `UniqueConstraintViolationException`), `remove()` + `DELETE /posts/{ulid}/vote`, `VoteWidget.svelte` с оптимистичным UI и откатом, `post.my_vote` в props; `PostVoteObserver` уже пересчитывал `score` — не дублировали. Тесты `VoteTest` (7). Чек-лист dev-06: 5 пунктов закрыто |
| **Фаза 6: комментарии + жалобы** | **сделано** (2026-11-22): `StoreCommentAction` (запись + `CommentPosted` в `post.{ulid}`; `ip_addr` передаётся из контроллера — Action не зависит от `Request`), `FlagPostAction` (жалоба + `PostFlagged` в `moderation.queue`, повтор → 422, псевдокод), `ResolveFlagAction` (транзакция: флаг + `moderation_actions`; `delete_post` → `status='deleted'` + `PostStatusChanged`), в админке появился второй исход «Удалить пост» с подтверждением. Тесты `ModerationFlowTest` (8) |
| **Фаза 6: теги — конвейер** | **сделано** (2026-11-22): `TagResolverService` (нормализация, алиасы с защитой от циклов, транзитивные импликации), `UpdatePostTagsAction` (единая точка: создание тегов, `post_tag`, канонический порядок ADR-0010, история, счётчики, `PostTagsUpdated`), `RenameTagAction` + `RewriteTagArraysJob`, `ApproveTagAliasAction`/`ApproveTagImplicationAction` + `ApplyTagAliasJob`/`ApplyTagImplicationJob` (пакетами, идемпотентно), `UpdatePostAction` (правка поста — больше не 500). **Загрузка постов переведена на единую точку** — раньше оба `ProcessUploaded*Job` писали `tags_array` напрямую. Тесты `TagPipelineTest` (10) |
| **Фаза 6: баны + автофлаг** | **сделано** (2026-11-22): `BanUserAction` (один активный бан — обновляется, `moderation_actions`, инвалидация `sessions` по `user_id`, `UserBanned` в `user.{id}`), `BanIpAction` (upsert по `ip_bans.ip_addr`; правило `unique` из запроса убрано — повторный бан обновляет), разбан логируется (`unban`), `AutoFlagPostJob` (порог `config/moderation.php` = 3: `status='flagged'` + `audit` + `PostStatusChanged`; ставится из `FlagPostAction`). Модерация Фазы 6 закрыта. Тесты `BanAndAutoFlagTest` (9), `AdminPagesTest` обновлён под upsert |
| **Фаза 6: заметки** | **сделано** (2026-11-22): `GeometryService` (4 типа, нормализация 0..1, обрезка по краям, округление 6 знаков, нулевая площадь → ошибка), `SaveNoteAction` (создание/обновление, `note_versions` со снимком, `NoteUpdated` в `post.{ulid}`), `NoteEditor` получил **рисование рамки мышью/пальцем** на превью поста (координаты подставляются в поля), `NoteOverlay` уже рендерил все 4 типа. Тесты `NotesFlowTest` (9) |
| **Фаза 6: художники + массовая правка — ФАЗА ЗАКРЫТА** | **сделано** (2026-11-22): `MergeArtistsAction` (перенос ссылок с дедупликацией, переподчинение алиасов/групп, аудит, удаление источника), `UrlNormalizerService` (канон URL: `www.`, слэш, `#fragment`, трекинг-параметры), `ArtistUrlObserver` через `#[ObservedBy]`, `MassEditTagsAction` + `MassEditTagsJob` с прогрессом в `job_tasks`. **`dev-phase-06.md` — 23/23** |
| **AI-Фаза 9 (переводы) — старт** | **сделано** (2026-11-22): команда `php artisan app:check-translations` (сканирует `$t(...)`/`translate(...)` в `resources/js`, сверяет с `lang/ru` и `lang/en`); по её отчёту добавлен пропущенный ключ `common.more`. Итог: **263 ключа, пропусков нет в обоих языках**. Осталось по чек-листу AI-9: доменные файлы `posts/tags/forum/pools/notes/dmails/users/admin`. Фаза 7 отмечена (Scribe отложен, каталог `docs/api-v1.md`) |
| **Фаза 7 (API v1): батчи A–D + остаток** | **сделано** (2026-11-22): Sanctum-аутентификация (`login`/`logout`/`tokens`), `ability`-middleware, лимиты 60/300/10; посты (чтение с cursor-пагинацией, upload через `CreatePostAction`, PATCH/DELETE, vote/unvote, favorite, flag); теги (list/show/related/autocomplete), алиасы и импликации (чтение + approve/reject), DMail (index/show), комментарии (list/store/delete), заметки (CRUD + версии), форум (индекс/тема/ответ), пулы (CRUD + состав), художники (list/show + ссылки), users (list/show/settings/blacklist), admin (баны, jobs, аналитика, жалобы). Каталог эндпоинтов — `docs/api-v1.md` |
| **Тесты API** | 15 файлов в `tests/Feature/Api/`: `AuthApiTest`, `PostsApiTest`, `PostUploadApiTest`, `TagsApiTest`, `TagAliasesApiTest`, `TagModerationApiTest`, `RelatedTagsApiTest`, `DmailsApiTest`, `CommentsApiTest`, `NotesApiTest`, `ForumApiTest`, `ForumReplyApiTest`, `PoolsApiTest`, `PoolsCrudApiTest`, `PoolPostsApiTest`, `ArtistsApiTest`, `UsersApiTest`, `UsersSettingsApiTest`, `UserBlacklistApiTest`, `AdminBansApiTest`, `AdminTasksApiTest`, `AdminFlagsApiTest` |
| **AI-Фаза 11 — ЗАКРЫТА (5/5)** | **сделано** (2026-11-23): `larabooru.develop/README.md` (запуск в Docker и без, почта `file`/`mailpit`/`smtp`, API v1 + `/docs`, роли, проверки, WSL-ловушки), `.env.example` дополнен `ANALYTICS_*`/`SECURITY_*`/`HASH_DRIVER`/`PREVENT_LAZY_LOADING`/`SLOW_QUERY_MS`; последний `TODO` в коде закрыт — реализован `UpdateArtistAction` (правка художника и ссылок) с тестами; CI уже покрывает Pint+PHPStan+Pest(≥70%)+TS-check+build+образ |
| Проверки | `php artisan test` — **558 passed** (2900 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **538 файлов** · `svelte-check` — **0/0** · `vp check` — чисто · `npm run build` — OK · `app:check-translations` — 274 ключа без пропусков · `TODO:` в `app/` — **0** |
| **Урок 2026-11-22 (1)** | **Статические пути — раньше динамических.** `tags/{slug}` перехватил `tags/autocomplete` и уронил 8 тестов. В `routes/api.php` статические объявляются первыми; правило записано комментарием. |
| **Урок 2026-11-22 (2)** | **Guard-кэш в тестах.** В одном тесте `auth:sanctum` помнит прошлый токен между запросами: «read-only» токен выглядел рабочим. Лечение — отдельные тесты на разные токены либо `auth->forgetGuards()` перед повторным запросом. |
| **Урок 2026-11-22 (3)** | **Схема моделей важнее догадок.** 500 в DMail API — из-за `orderByDesc('updated_at')` у `dmail_threads` (append-only, поля нет) и связей `sender`/`recipient` вместо `from`/`to`. Перед контроллером читать ресурс и модель целиком. |
| Git | батч A Фазы 7 — `114a6c3` |

## Итог дня 2026-11-21 (коротко)

| Что | Результат |
|-----|-----------|
| **AI-Фаза 7, батч D1 «Профиль»** | **закрыт**: `pages/profile/{Show,Edit,Blacklist,Subscriptions}.svelte`, `ProfileController` (show/edit/update/blacklist/subscriptions/storeSubscription/destroySubscription), `UpdateTagBlacklistRequest`, `StoreTagSubscriptionRequest`; чёрный список — `text[]` через `PostgresArray`; **аватар: загрузка работает** (`avatars/{md5}.{ext}`, старый файл удаляется, отдаётся через `/media/...`), ресайз — Фаза 6 |
| **Батч D2 «DMail»** | **закрыт**: `pages/dmails/{Index,Show,Create}.svelte`, `DmailController` (index/show/create/store; thread by ULID, участники проверяются, ответ в тред), `from_name` в `DmailResource`; отправка — inline-insert (решение человека), broadcast `DmailReceived` — Фаза 6 |
| **Найдено и исправлено** | маршруты профиля назвал `profile.edit/update` — **эти имена уже заняты starter kit** (`/settings/profile`): Wayfinder сгенерировал дубли (`Duplicated export 'edit'`) → **сборка падала**, а 4 теста настроек начали ходить на мой эндпоинт. Переименовал в `account.*` (URL остались `/profile…`) — тесты и сборка зелёные. Плюс `@property` в `UserBlacklistedTag` для PHPStan |
| **UI: единый контейнер страниц** | **исправлено** (2026-11-21, по замечанию человека): контент прилипал к краям — отступы задавала только часть страниц. Контейнер перенесён в `resources/js/layouts/AppLayout.svelte` (`mx-auto w-full max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8`), шапка остаётся во всю ширину. Убран двойной padding: `Dashboard.svelte`, `Dev/UiKit.svelte`, `layouts/settings/Layout.svelte` |
| **UI: селекты только из набора** | **исправлено** (2026-11-21, по замечанию человека): нативные `<select>` (системный список — белый, выпадает из тёмной темы) заменены на `components/ui/select` в 8 файлах — `posts/{Create,Edit,Index}`, `tags/{Index,Edit,Aliases,Implications}`, `notes/NoteEditor`. В GET-фильтрах значение Select дублируется скрытым `<input name=…>` (форма отправляет FormData), в алиасах/импликациях id тега передаются строками (`'integer'` в FormRequest принимает числовые строки). Правило: в страницах — только компоненты из `components/ui/*` |
| **UI: выбор получателя DMail** | **исправлено** (2026-11-21, по замечанию человека): вместо ручного ввода ID — `components/users/UserPicker.svelte` (ввод + debounce 250 мс) и `GET /users/search` (`UserSearchController`, только `id`/`name`, исключает себя и `receive_dmails = false`, лимит 10, минимум 2 символа); в props значение остаётся внутренним `id` |
| **Handle пользователя (ADR-0023)** | **сделано** (решение владельца 2026-11-21): `users.handle varchar(32) unique not null` + миграция с бэкфиллом из локальной части e-mail (`test`, `komarova.maria`, `timofej69`); `HandleGenerator` (формат `[a-z0-9_.-]{3,32}`, дедупликация), генерация при регистрации, правка в профиле (unique с игнорированием себя), `auth.user.handle` в Inertia-props; поиск получателя DMail — **префикс по handle + подстрока по ФИО**; `UserFactory` генерирует handle |
| **Тестовые пользователи-герои** | **создано** (2026-11-21, по запросу человека): `@raziel` (Raziel), `@solmyr`, `@sandro`, `@crag_hack`, `@gelu`, `@catherine` — пароль `password`, `<handle>@example.com`, роль `user`, e-mail подтверждён, био; аватарки — **сгенерированные заглушки** 512×512 (градиент + монограмма + эмблема героя), скрипт `database/seeders/generate-hero-avatars.py`, файлы в `storage/app/media/avatars/<handle>.png` (в git не попадают — медиа-диск). Настоящий арт можно положить файлами с теми же именами, БД менять не нужно.
  - Живут **только в контейнерной БД** (id 22–27), которую использует приложение; копии из Windows-БД (id 13–18) удалены 2026-11-21 по просьбе человека |
| **UI: индикатор загрузки** | **исправлено** (2026-11-21, по замечанию человека): полоса Inertia была цвета `#4B5563` — на тёмной теме её не видно → `var(--primary)` (цвет текущей палитры) + `showSpinner` (спиннер в правом верхнем углу); `Button` рисует спиннер толще (`strokeWidth={3}`); все 7 auth-форм переведены с ручного `{#if processing}<Spinner />` на `loading={processing}`; попутно первая нормализация форматирования (`vp check`: 0 ошибок и 0 предупреждений, убран избыточный `PostRating \| string`) |
| **Тестовые герои — в правильной БД** | **исправлено** (2026-11-21): приложение работает со стеком **в WSL**, а герои были созданы в **Windows-БД** → логин `raziel@example.com` падал с «Неверный e-mail или пароль». Миграция `handle` и сид выполнены в контейнере (`wsl -e docker exec laraboorudevelop-app-1 …`), героев 6 (id 22–27, пароль `password`); `email_verified_at` ставится через `forceFill` (поле не в `fillable`, иначе `MustVerifyEmail` не пускает). Вход проверен curl: 302 → `/dashboard`, `/profile` → 200 |
| **Уведомления DMail** | **сделано** (2026-11-21, по замечанию человека): успешная отправка → тост **«Сообщение отправлено»** (`common.dmail_sent` вместо generic «Изменения сохранены»); открытие треда помечает письма адресата прочитанными (`has_seen`); `unreadTotal` на `/dmails` синхронизирует клиентский счётчик `dmailCount`; блокировки: нельзя писать самому себе (`common.dmail_self`) и тому, кто отключил приём (`common.dmail_recipient_off`) — письмо не создаётся. Тесты: +4 (в файле 17). Осталось на батч D: бейдж непрочитанных в навигации и продюсер `DmailReceived` (Фаза 6) |
| **AI-Фаза 7, батч D3 «Админка: пользователи и баны»** | **закрыт** (2026-11-21): `pages/admin/users/{Index,Show}.svelte`, `admin/bans/{Index,Create}.svelte`, `admin/ip-bans/{Index,Create}.svelte`; контроллеры `AdminUserController` (index/show/updateRole), `BanController`, `IpBanController`; `AdminUserResource`, `BanResource`, `IpBanResource`, `StoreBanRequest`, `StoreIpBanRequest`; доступ — `users.view`/`users.ban`/`users.role.update`; сайдбар получил навигацию по разделам и админке (по правам из `auth.user.permissions`); тесты `AdminPagesTest` (8) |
| **AI-Фаза 7, батч D4 «Админка: модерация и служебное»** | **закрыт** (2026-11-21): `pages/admin/flagged/Index.svelte` (**real-time `moderation.queue`**), `admin/jobs/Index.svelte` (**real-time `admin.dashboard` → `JobFailed`**, фильтр по статусу), `admin/analytics/Dashboard.svelte` (заглушка: счётчики + агрегаты), `admin/settings/Index.svelte` (личные настройки + платформа); контроллеры `AdminFlaggedController` (index/resolve), `AdminJobController`, `AdminAnalyticsController`, `AdminSettingsController`; `FlaggedPostResource` получил `post_ulid`/`post_preview`; в сайдбар добавлены пункты жалоб/задач/аналитики/настроек по правам; тесты `AdminToolsPagesTest` (5). Итог по real-time: **все 4 подписки включены** |
| Проверки на конец дня | `php artisan test` — **314 passed** (2031 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **412 файлов** · `svelte-check` — **0/0** · `vp check` — **0 предупреждений** · `npm run build` — OK |
| Git | `54272c5` запушен; батч D1+D2 — текущим коммитом |

## Итог дня 2026-11-19 (коротко)

| Что | Результат |
|-----|-----------|
| **AI-Фаза 7, батч A «Посты»** | **закрыт** вертикальным срезом: `pages/posts/{Index,Show,Edit,Favorites}.svelte` (props по контракту), `Create.svelte` переведён на `TagInput`; тонкие контроллеры `PostController` (index/show/edit/update/destroy/vote/flag) + `FavoriteController` + `CommentController` + `NoteController`, маршруты в `routes/web.php`, авторизация атрибутом `#[Authorize]` |
| Новое в поддержку страниц | `app/Support/Inertia/PaginationProps.php` (форма `{data, meta, links[]}` строго по контракту), `ui/PaginationLinks.svelte`, `PostTagHistoryResource`, `Post::tagHistories()`, `PostDetailResource`/`CommentResource` отдаются через `resolve()` (Inertia иначе оборачивает в `data`) |
| Заготовки Actions (Фаза 6) | `Posts/UpdatePostAction`, `Posts/VotePostAction`, `Moderation/FlagPostAction`, `Notes/SaveNoteAction`, `Comments/StoreCommentAction` + псевдокод `docs/pseudocode/{Posts/VotePostAction,Moderation/FlagPostAction,Notes/SaveNoteAction}.md` |
| Real-time на странице поста | подписки `post.{ulid}`: `CommentPosted` (добавляет комментарий), `PostScoreChanged` (оценка), `NoteUpdated`/`PostStatusChanged` (частичный reload) — **закрывает 2 из 4 хвостов Фазы 5.4** |
| Найдено и решено | Laravel-ресурс в Inertia оборачивается в `data` (он `Responsable`) → `resolve()`; форма пагинации Laravel (`links` — объект) не совпадает с контрактом → `PaginationProps`; `CommentResource` не отдавал автора → добавлен `author {id, name}`; `frames` — не связь `Post` (кадры читает `MediaUrl`) |
| **AI-Фаза 7, батч B «Теги и художники»** | **закрыт** (2026-11-19): `pages/tags/{Index,Show,Edit,Aliases,Implications}.svelte` (`Tags/Index` строго по контракту), `pages/artists/{Index,Show,Edit}.svelte`; контроллеры `TagController`, `TagAliasController`, `TagImplicationController`, `ArtistController` + маршруты (статические `tags/aliases`/`tags/implications` объявлены до `tags/{tag:slug}`); заготовки `RenameTagAction`/`ApproveTagAliasAction`/`ApproveTagImplicationAction`/`UpdateArtistAction` + псевдокод `docs/pseudocode/Tags/*`; `TagImplicationResource` получил `predicate_name`/`consequent_name`; тесты `TagArtistPagesTest` (8) |
| **AI-Фаза 7, батч C «Сообщество»** | **закрыт** (2026-11-19): `pages/forum/{Index,Show,Create,Edit}.svelte` (+ real-time `forum.topic.{ulid}`), `pages/pools/{Index,Show,Create,Edit}.svelte`, `pages/comments/Index.svelte` (модерация), `pages/notes/Index.svelte` + `notes/NoteEditor.svelte` (встроен в страницу поста); контроллеры `ForumTopicController`, `ForumPostController`, `PoolController`, `PoolPostController` + расширены `CommentController`/`NoteController`; `UpdateForumTopicRequest` (новый: тема создаётся с первым сообщением); `creator_name` в `ForumTopic/ForumPost/PoolResource`; у `Pool` добавлен псевдоним `creator()` (в ресурсе объявлялся relationship, которого не было); тесты `CommunityPagesTest` (8) |
| Проверки на конец дня | `php artisan test` — **283 passed** (1667 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **390 файлов** · `svelte-check` — **0/0** · `npm run build` — OK |
| **Конец сессии 2026-11-21** | дерево чистое, `main` = `origin/main` (`ea42d92`), всё запушено. Закрыто за день: профиль (+аватар), DMail (+выбор получателя, уведомления), `handle` (ADR-0023), тестовые герои с аватарками, UI-контейнер/селекты/индикатор загрузки, админка (пользователи, баны, IP-баны, жалобы, задачи, аналитика, настройки). Следующий блок — **батч E (auth-страницы)**, после него фаза 7 закрыта (22/22) |
| Git | `a435641` (батч A), `3c47b6b` (батч B), `6d4cb70` (батч C) запушены; эта правка памятки — отдельным коммитом |

**Ключевые файлы дня:** `larabooru.develop/resources/js/pages/posts/{Index,Show,Edit,Favorites,Create}.svelte`, `resources/js/components/comments/*`, `resources/js/components/ui/pagination-links/*`, `resources/js/types/comment.ts`, `app/Http/Controllers/{Post,Favorite,Comment,Note}Controller.php`, `app/Support/Inertia/PaginationProps.php`, `app/Http/Resources/JsonApi/PostTagHistoryResource.php`, `app/Actions/**` (5 заготовок), `routes/web.php`, `tests/Feature/Pages/PostPagesTest.php` (7), `docs/props-contract.md`, `docs/pseudocode/*`.

**Открытые вопросы батча A:** 404 vs 403 для `private`-постов (ADR-0020 против `PostPolicy::view()`), редирект после загрузки (`home` против `posts.show`), выбор `ui/Pagination` (курсорная) vs `ui/PaginationLinks` (страничная) — зафиксировано в `docs/ai-phase-07.md`.

## Итог дня 2026-11-18 (коротко)

| Что | Результат |
|-----|-----------|
| Dev-страница приёмки: медиа | **исправлено**: демо-данные ссылались на несуществующие `/media/*` — карточки показывали пустые рамки; заменено на SVG data-URI (`preview`/`sample`/кадр видео/аватар). Коммит `54654db` |
| Темы и цветовые схемы (**ADR-0022**) | **сделано**: 7 популярных палитр (Nord, Dracula, Solarized, Gruvbox, Catppuccin, Tokyo Night, Rosé Pine) + базовая, у каждой дневной и ночной вариант; `data-theme` на `<html>`, cookie `color_scheme` + localStorage, Blade без мигания; селектор `ColorSchemeTabs` в «Внешний вид» и на `/dev/ui-kit` |
| Dev-страница: переключатель день/ночь | **исправлено** (жалоба 2026-11-18): на `/dev/ui-kit` был только селектор палитры — добавлен `AppearanceTabs` (день/ночь/система) рядом; подписи режима переведены (`common.appearance_light|dark|system|label`, ru/en) вместо хардкода по-английски |
| Баг: кнопка Modal не открывала диалог | **исправлено** (жалоба 2026-11-18): `DialogTrigger`, `DialogClose`, `SheetClose`, `DropdownMenuItem` отдавали в снипет `asChild` ключ `onClick` (camelCase). Svelte 5 разбирает спред как `key.slice(2)` → слушатель вешался на несуществующее событие `Click`, кнопка молча ничего не делала. Заменено на `onclick` (как в рабочем `DropdownMenuTrigger`); в компонентах — поясняющие комментарии, регрессионный тест `tests/Feature/FrontendSnippetEventsTest.php` (проверен: падает на старом паттерне) |
| Modal: ESC, focus trap, портал | **исправлено** (жалоба 2026-11-18): `ui/dialog/*` был **самописным** (контекст + условный рендер) — не было ни ESC, ни focus trap, ни портала, хотя пункт 6.1 их требует. Компоненты переписаны на примитивы bits-ui: `Portal`/`Overlay`/`Content` (EscapeLayer + FocusScope + ScrollLock + DismissibleLayer), `Title`/`Description` дают `aria-labelledby`/`describedby`. Локальный API сохранён (`asChild`, `DialogFooter`), потребители обновлены (`DeleteUser`, dev-страница), неиспользуемый `dialog/context.ts` удалён |
| **Фаза 5.1/5.3 — события и троттлинг** | **сделано**: 13 broadcast-событий в `app/Events/` (`ShouldBroadcast`, `broadcastOn()`/`broadcastWith()` по разделу 6, короткое имя через `Concerns/BroadcastsAsShortName`, приватность через `Concerns/BroadcastsOnPostChannel`); продюсеры `PostObserver` → `PostStatusChanged`, `JobFailureReporter` → `JobFailed`, `PostVoteObserver` → джоб троттлинга; `Jobs/BroadcastPostScoreChangedJob` (`ShouldBeUnique`, `uniqueFor=5`); тесты `tests/Feature/Broadcast/BroadcastEventsTest.php` (8) |
| **Фаза 5.5 — Reverb-деплой** | **сделано**: nginx `location /app/*` (WebSocket-прокси с динамическим резолвингом), `REVERB_SCALING_ENABLED=true`/`REVERB_SCALING_CHANNEL` в compose и `.env.example`, закомментированный TLS-блок для prod, `BROADCAST_CONNECTION=reverb` и `VITE_REVERB_*` в локальном `.env` |
| **Живая проверка (Docker-стек)** | стек поднят (7/7: postgres/redis healthy, app, nginx, horizon, reverb, vite); `/broadcasting/auth` гостю → 403, `GET /` → 200, `/app/{key}` через nginx отвечает как прямой порт; **сквозной смоук пройден**: `PostStatusChanged` → очередь → `queue:work` → WebSocket-подписчик получил `RECEIVED PostStatusChanged: {"post_ulid":"…","status":"active"}` |
| **Найдено живой проверкой** | (1) **имя события**: без `broadcastAs()` Laravel отправляет FQCN `App\Events\PostStatusChanged`, клиент с коротким именем не получил бы ничего → добавлен трейт `BroadcastsAsShortName` + проверка в тестах; (2) в локальном `.env` не было `VITE_REVERB_*` — браузерный Echo не создавался; (3) `QUEUE_CONNECTION=database`, а Horizon в Docker работает только с Redis — для доставки нужен `queue:work` |
| Проверки на конец дня | `php artisan test` — **260 passed** (1212 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **364 файла** · `svelte-check` — **0/0** · `npm run build` — OK |
| Git | `54654db`, `c6c1a55`, `f1502f6`, `2b4df10`, `ec2db67`, `db5d133` (Фаза 5) запушены; после них — только правки этой памятки, их надо закоммитить |

**Ключевые файлы дня:** `resources/css/app.css` (16 блоков токенов схем), `resources/js/lib/theme.svelte.ts`, `resources/js/types/ui.ts`, `resources/js/components/ColorSchemeTabs.svelte`, `resources/js/pages/settings/Appearance.svelte`, `resources/js/pages/Dev/UiKit.svelte`, `app/Http/Middleware/HandleAppearance.php`, `resources/views/app.blade.php`, `bootstrap/app.php`, `tests/Feature/AppearanceThemeTest.php`, `docs/adr/0022-themes-and-color-schemes.md`, `lang/{ru,en}/common.php`.

## Итог дня 2026-11-17 (коротко)

| Что | Результат |
|-----|-----------|
| Блок 4.4 (API, отложен с Фазы 4) | **закрыт по API-части**: `POST /api/v1/posts/search` (JSON:API + cursor-пагинация) и `GET /api/v1/tags/autocomplete`; каркас `routes/api.php` + `api:` в `bootstrap/app.php`, настройки в `config/api.php` |
| `TagInput.svelte` | **перенесён в AI-Фазу 6** (решение дня): эндпоинт автодополнения готов, компонент закрывается вместе с `TagPill.svelte` |
| Найдено и исправлено | cursor-ветка `JsonApiResource::paginationMeta()` не отдавала `has_more` (требование 7.2/ADR-0009); в `with(['favorites' => …])` замыкание получает `HasMany`, а не `Builder` (поймано тестом на `is_favorited`) |
| ТЗ real-time (Фаза 5 разработчика) | **противоречие снято, ADR-0021**: эталон — 13 событий таблицы раздела 6; зафиксированы payload'ы `broadcastWith()`; `PostUploaded` остаётся доменным (не broadcast) событием, `PostProcessed` не создаётся; на публичных каналах нет broadcast для `private`-постов (ADR-0020); каналы — базовая нотация без префиксов (`presence.online` → `online`) |
| Фаза 5, каркас real-time | **сделано по решению человека (ADR-0021 п. 9)**: `routes/channels.php` — 7 каналов с авторизацией (+6 тестов) и подключение через `withBroadcasting()`; клиентский слой `lib/echo.ts`, `composables/useEcho.ts`, `usePresence.ts`, `stores/notifications.ts`, типы 13 событий в `types/events.ts`, инициализация в `app.ts`, подписка на DMail в `AppLayout.svelte`; `laravel-echo ^2.6.3` + `pusher-js ^8.6.0` |
| AI-Фаза 6, батч A (6.1 UI-kit) | **сделан**: `Button` + `loading`; `Badge` + 5 категорий тегов (ADR-0010); новые `Textarea`, `Radio`/`RadioGroup` (bits-ui), `Tabs` (4 файла), `Pagination` (курсорная, ADR-0009) + `types/pagination.ts`, `EmptyState`; ключи `common.pagination_prev|next|label`. Существующие shadcn/стартер-кит компоненты не дублировались (решение дня) |
| AI-Фаза 6, батч B (6.2 + доменные 6.3) | **сделан**: `forms/FormField`; `tables/{DataTable,DataTableRow}`; `posts/{PostCard,PostGrid}` (видео по `file_ext` ∈ webm/mp4, постер — кадр `preview`); `tags/{TagPill,TagInput}` (debounce 200 мс к `/api/v1/tags/autocomplete` через Wayfinder); `users/UserAvatar`; `notes/NoteOverlay` (4 типа геометрии); типы `types/{tag,post,table}.ts`; ключи `common.tags_*` |
| AI-Фаза 6, батч C (приёмка) | **сделан**: `resources/js/pages/Dev/UiKit.svelte` — все компоненты 6.1–6.3 во всех состояниях; маршрут `GET /dev/ui-kit` в `routes/web.php` (local + тесты, в prod нет); тест `tests/Feature/DevUiKitTest.php`. **Фаза 6 закрыта** |
| Проверки на конец дня | `php artisan test` — **249 passed** (1132 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **345 файлов** · `svelte-check` — **0/0** · `npm run build` — OK |
| Git | `edec73b` (человек) · `543193d` (батч A) · `db9a47c` (чистка индекса) · `ab34036` (батч B) · `27764e0` (батч C — закрытие Фазы 6). Дерево чистое, `main` = `origin/main` |

**Ключевые файлы дня:** `routes/api.php`, `routes/channels.php`, `config/api.php`, `bootstrap/app.php`, `app/Http/Controllers/Api/V1/{PostSearchController,TagAutocompleteController}.php`, `app/Http/Requests/Api/{SearchPostsRequest,TagAutocompleteRequest}.php`, `app/Http/Resources/JsonApi/JsonApiResource.php` (`has_more`), `resources/js/{lib/echo.ts,types/events.ts,composables/useEcho.ts,composables/usePresence.ts,stores/notifications.ts,app.ts,layouts/AppLayout.svelte,types/global.d.ts}`, `tests/Feature/Api/{PostSearchEndpointTest,TagAutocompleteEndpointTest}.php`, `tests/Feature/Broadcast/ChannelAuthorizationTest.php`, `docs/adr/0021-realtime-event-payloads.md`.

**Решения дня:**
- **API поиска:** параметры эндпоинтов в ТЗ не описаны — приняты `tags` (список строк, `-тег` исключает), `query`, `per_page`, `cursor`; автодополнение — `q`, `category`, `limit`; доступ регулирует настройка `api.public_read` (`API_PUBLIC_READ`, по умолчанию публично по ADR-0013, `false` → `auth:sanctum`). Rate limiting, abilities токенов и остальные `/api/v1/*` — Фазы 7 и 9 разработчика.
- **Real-time:** ADR-0021 — эталон 13 событий, `PostUploaded` доменное, `PostProcessed` не создаётся, `broadcastAs()` не переопределяется, приватные посты не уходят в публичные каналы; AI по явному решению человека сделал каналы с авторизацией и клиентский слой вместо «пустой заготовки» (ADR-0003 п. 8 уточнён).

> **Рабочая папка сессии — `D:\Work folder\Orphen\AI Projects\larabooru\`** (здесь лежат `AGENTS.md`, `docs/` и проект `larabooru.develop/`). GitHub: <https://github.com/alexrzl/larabooru> (private).

## Итог дня 2026-11-16 (коротко)

| Что | Результат |
|-----|-----------|
| AI-Фаза 5, батч A (5.1 Resources) | **закрыт, закоммичен** (`6ffbbcc`, 20:59): свой JSON:API-слой (`JsonApiResource/Collection/Document`) + 20 ресурсов + `MediaUrl`; 10 тестов; 210 passed |
| AI-Фаза 5, батч B (5.2 FormRequests) | **закрыт** (в рабочем дереве): 24 FormRequest по чек-листу, правило `NoteGeometry`, 15 тестов; прогон и ревью вскрыли 3 реальные проблемы — исправлены (лимит `source`, резолвинг route-параметров и сброс `actingAs()` в тестовом helper'е) |
| AI-Фаза 5 | **закрыта целиком**, чек-лист `docs/ai-phase-05.md` отмечен |
| Проверки на конец дня | `php artisan test` — **225 passed** (1022 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — **334 файла** |
| Git | `main` = `origin/main`, дерево чистое; коммиты дня: `6ffbbcc` (батч A) и `e64579f` (батч B, 29 файлов) + коммит(ы) этой памятки |

**Ключевые файлы дня:** `larabooru.develop/app/Http/Requests/*` (24 класса), `app/Rules/NoteGeometry.php`, `tests/Feature/Api/FormRequestsTest.php`, `tests/Feature/Api/JsonApiResourcesTest.php`, `app/Http/Controllers/PostController.php` (переведён на `StorePostRequest`), `config/media.php` (`image_max_kb`/`video_max_kb`), `docs/ai-phase-05.md`.

## Итог дня 2026-11-15 (коротко)

| Что | Результат |
|-----|-----------|
| AI-Фаза 4 (Factories и Seeders) | **закрыта**: 37 фабрик (добавлены `PostFactory::withFiles()`/`withVideo()`), сидеры `TagCategorySeeder` (11 тегов по 5 категориям, идемпотентно) и `TestDataSeeder` (10 пользователей / 50 постов / 20 тегов / 5 пулов; режимы «метаданные» и `SEED_WITH_MEDIA=true`), `config/seeding.php` |
| Приёмка AI-Фазы 4 | `php artisan db:seed --class=TestDataSeeder` → 50 постов, 150 `post_files`, 20 тегов, 5 пулов, 46 комментариев, 95 избранного (~3 с); `SEED_WITH_MEDIA=true` → реальные изображения через штатный job |
| Фаза 4 разработчика (поиск и кэширование) | **закрыта**: блоки 4.1 (полнотекст), 4.2 (счётчики), 4.3 (кэш); отложены только `/api/v1/posts/search`, `/api/v1/tags/autocomplete` и `TagInput.svelte` — до AI-Фазы 5 |
| Проверки на конец дня | `php artisan test` — **200 passed** (799 assertions) · PHPStan level 7 — **0 ошибок** · `pint --test` — 283 файла |
| Приёмка Фазы 4 | ✅ булева логика тегов · ✅ полнотекст через `tsvector` (словари `simple`/`russian`) · ✅ автоматические счётчики · ✅ инвалидация кэша |
| Окружение | Docker-стек не запущен; локальный PostgreSQL 18.6, 47 миграций; dev-БД засеяна тестовыми данными |
| Git | `main` = `origin/main`, дерево чистое; коммиты дня: `fcdb03a`, `95368fc`, `4d0136d`, `fb6f833`, `ca6ede7`, `5f0a3d1` |

**Ключевые файлы дня:** `app/Services/Search/PostSearchService.php`, `app/Services/Counters/CountersService.php`, `app/Services/Tags/RelatedTagsService.php`, `app/Support/Postgres/{TsQuery,TextArray}.php`, `app/Observers/{Post,Pool,PostVote,Favorite}Observer.php`, `app/Repositories/{Post,Tag,User}Repository.php`, `app/Events/PostTagsUpdated.php`, `app/Listeners/InvalidateRelatedTagsCache.php`, `app/Jobs/{RecomputeAllCountersJob,RecomputeRelatedTagsJob}.php`, `database/migrations/2026_11_15_120000_implement_search_vector_functions.php`, `database/seeders/{TagCategorySeeder,TestDataSeeder}.php`, `config/seeding.php`, `routes/console.php`, тесты `tests/Feature/{Search,Counters,Cache,Seeders,Factories}/*`.

**Осознанные ограничения, зафиксированные в коде и docs:** счётчики пулов и массовые операции query builder не вызывают событий моделей — выравнивает ночной `RecomputeAllCountersJob` (для пулов ещё Actions Фазы 6); `simple`-парсер разбивает `cat_ears` на токены `cat`/`ears` — частичные запросы с `_` покрывает `pg_trgm`.

## Итог дня 2026-11-14 (коротко)

| Что | Результат |
|-----|-----------|
| AI-Фаза 2 (миграции) | закрыта: 46 миграций в 4 батча, схема по разделу 4 |
| Фаза 2 разработчика | закрыта: auth (2.1), RBAC (2.2), Inertia-props (2.3), 12 Policies + `#[Authorize]` |
| AI-Фаза 3 (модели) | закрыта: 31 модель в 4 батча, 39 тестов |
| Фаза 3 разработчика (медиа) | закрыта: сервисы, очередь, хранение/раздача, UI загрузки; ADR-0019/0020 |
| Ручная проверка в Docker | изображение 1080×1080 и видео 2560×1440 загружены через UI и обработаны: `active`, `original/preview/sample`; `/media/...` → 200 |
| Проверки на конец дня | `php artisan test` — **161 passed** (618 assertions) · PHPStan 0 · `pint --test` 256 файлов · `svelte-check` 0/0 · `npm run build` OK |
| Docker | 6 сервисов Up (postgres/redis healthy), Vite остановлен (собранные ассеты), `public/hot` удалён |
| Git | `main` = `origin/main`; последние коммиты: `dd5839f`, `f0353f6`, `1f6e523`, `25220c0`, `99e4aea` |

**Найдено и исправлено при ручной проверке (3 бага):** видео уходило в image-job (`ImageDecoderException`); в контейнере использовались Windows-пути ffmpeg (`ExecutableNotFoundException`); Horizon создавал файлы с umask 077 (нечитаемы php-fpm) + `Storage::disk()->response()` падал на `fpassthru(null)`.

**Ключевые файлы дня:** `app/Services/{ImageProcessing,Media}/*`, `app/Jobs/*`, `app/Http/Controllers/{PostController,MediaController}.php`, `app/Policies/*` (12), `app/Models/*` (31), `database/migrations/*` (46), `resources/js/pages/posts/Create.svelte`, `resources/js/components/posts/UploadZone.svelte`, `docker-compose.yml`, `vite.config.ts`, `docs/adr/0018–0020`.

## Итог дня 2026-11-13 (коротко)

| Что | Результат |
|-----|-----------|
| Фаза 0 | закрыта: 17 ADR в `docs/adr/`, `docs/props-contract.md`, формат псевдокода |
| AI-Фаза 1 | закрыта: Laravel 13.42 + Svelte starter kit, пакеты инфраструктуры и медиа-стека, локализация ru/en, Passkeys выключены (ADR-0012) |
| Фаза 1 разработчика | закрыта: Docker (7 сервисов), CI зелёный (тесты + образ в GHCR), конфиги, Sentry/JSON-логи/`/health` |
| Проверки на конец дня | `php artisan test` — **54 passed** (196 assertions) · PHPStan level 7 — 0 ошибок · `pint --test` — 84 файла · `svelte-check` — 0 ошибок · `npm run build` — OK · `GET /health` — 200 |
| Docker | `docker compose up` — 7/7 сервисов; `GET /` → 200 (Inertia, `lang="ru"`); чек-лист 1.4.6 пройден локально и в контейнере |
| Git | `main` = `origin/main`; последние коммиты: `d44b92e` (Docker-стек), `a3bf26c` (npm) |

**Карта ключевых файлов, созданных/изменённых сегодня** (рабочее дерево чистое, всё в git):

- Документы: `docs/adr/*` (17 ADR + `README.md`), `docs/dev-phase-00.md`, `docs/dev-phase-01.md`, `docs/ai-phase-01.md`, `docs/PROGRESS.md`, `TZ_AI.md`, `TZ_DEVELOPER.md`.
- Docker: `larabooru.develop/Dockerfile`, `docker-compose.yml`, `.dockerignore`, `Makefile`, `docker/nginx/default.conf`, `docker/php/conf.d/{app,dev,opcache}.ini`, `docker/postgres/init/01-extensions.sql`.
- CI: `.github/workflows/tests.yml`, `.github/dependabot.yml` (в **корне** репозитория).
- Конфиги: `config/{app,database,horizon,reverb,sentry,logging,media,media-library,intervention-image,laravel-ffmpeg,filesystems}.php`, `.env.example`, `phpunit.xml`.
- Код: `app/Http/Controllers/HealthController.php`, `app/Http/Middleware/{SetLocale,HandleInertiaRequests}.php`, `app/Providers/HorizonServiceProvider.php`, `app/Models/User.php` (трейт `HasRoles`).
- Фронтенд: `resources/js/{stores/locale.ts, composables/useT.ts, types/global.d.ts, app.ts, pages/Dashboard.svelte, layouts/AppLayout.svelte}`.
- Локализация: `lang/ru/{common,validation,auth,passwords,pagination}.php`, `lang/en/{common,validation,auth,passwords,pagination}.php`.
- Тесты: `tests/Feature/{HealthCheckTest,LocalizationTest,MediaConfigTest,ExampleTest}.php`, `tests/Feature/Auth/PasskeysDisabledTest.php`.

## Где мы сейчас

| Параметр          | Значение                                                          |
|-------------------|-------------------------------------------------------------------|
| Фаза разработчика | **Фазы 0–10 закрыты** (6 — 2026-11-22; 7–10 — 2026-11-23). В Фазе 0 открыт только **выбор хостинга prod**. **Фаза 11 «E2E/нагрузка» — 4 из 5** (`tsc`, покрытие 91.3%, k6, ZAP; открыт пункт real-time — доставка событий Reverb). **Фаза 12 «Деплой» — 0 из 8**, ждёт хостинг |
| AI-фаза           | **Все AI-фазы 1–11 закрыты** (последняя — AI-11 «Финальная сборка», 2026-11-23). AI-очередь пуста |
| Статус            | **Стенд в WSL**: Docker-стек (app, nginx :8000, postgres, redis, reverb, horizon, vite, mailpit :8025) и **контейнерная** PostgreSQL; 6 тестовых героев (`raziel@example.com` … `catherine@example.com`, пароль `password`), админ `test@example.com`; локальный PostgreSQL 18.6 — отдельная БД, приложением не используется; закрыты API v1 (17/17), аналитика, безопасность (22/22), оптимизация (12/12); проверки 2026-11-25 — **664 passed** (3312 assertions) / PHPStan 0 / pint 567 / svelte-check 0-0 / vp check 0 / tsc 0 / покрытие 91.3% / build OK; dev-стек на :8000, prod-контур отдельно на :8001 (`larabooru-prod`) |
| Пост-ревью        | **Волна 6 закрыта целиком (4/4), все волны 1–6 закрыты** (21 батч). Важные (16) — закрыты; средние (38) — закрыты, частичные остатки С24/С25/Н18 зафиксированы как решения; несрочные (20) — закрыты либо отложены с обоснованием: 6.1 — Н10, Н11, Н12, Н14, С15; 6.2 — Н1, Н3, Н6, Н16, Н25; 6.3 — Н23, Н13, С22; 6.4 — Н7, С20. Коммиты `bd2571c`…`5f74549`, `54bcbd6`, `3e7ea69`, `73448a5`, `9e1ed46`, `d405fbf`, `883322e`, `586d812`, `5981646`, `1e11772`, `f7c6bd1`, `b761e67`, `a1e2abd`, `c7aced9` (фикс `policy.xml` вне батча), `63139ca` (формат), `b1f24ea`, `7a1e7c1`, `e63e61b`. Разбор и план — `../CODE_REVIEW_REMEDIATION_PLAN_2026-11-23.md` |
| Проект            | `larabooru.develop/` — Laravel 13.42 + Svelte starter kit, PostgreSQL 18.6 (хост) / 16 (Docker) |

## Сделано

- [x] Пройдены все 19 пунктов чек-листа Фазы 0 (`docs/dev-phase-00.md`) — по каждому задан вопрос с вариантами, ответы записаны.
- [x] Созданы 17 ADR в `docs/adr/` + индекс `docs/adr/README.md` (таблица решений + список открытых правок мастер-документов).
- [x] `docs/props-contract.md` — утверждён как есть (глобальные props + 6 ключевых страниц; остальные страницы — по образцу `*Resource`) — ADR-0017.
- [x] Формат псевдокода (`TZ_DEVELOPER.md`, раздел 11) и правило «AI пишет псевдокод для задач `TZ_AI.md` 0.5» согласованы без изменений — ADR-0017.
- [x] Медиа-стек зафиксирован: `intervention/image` v4 + Imagick, `pbmedia/laravel-ffmpeg` v8, видео WebM+MP4 на старте, `spatie/laravel-medialibrary` — **нужна** — ADR-0006/0007/0008.
- [x] Инфраструктурные решения: Reverb (ADR-0003), поиск `tsvector` (ADR-0004), локальный диск `media` (ADR-0005), RBAC spatie (ADR-0002), JSON:API + cursor (ADR-0009).
- [x] Решения по политике: Passkeys (ADR-0012), открытая регистрация / гость только читает / 2FA опционально (ADR-0013), лимиты 50 МБ / 500 МБ (ADR-0014), окружения local/staging/prod (ADR-0015), email SMTP (ADR-0016), формат тегов (ADR-0010), геометрия заметок (ADR-0011), схема БД (ADR-0001).
- [x] **Git и GitHub настроены:** установлены Git 2.56.0 и GitHub CLI 2.104.0 (winget), вход в аккаунт `alexrzl`, автор коммитов — `alexrzl <26258152+alexrzl@users.noreply.github.com>`.
- [x] **Репозиторий создан:** документы и проект перенесены в `AI Projects\larabooru\`, `git init` (ветка `main`), первый коммит `00d1bab` (53 файла), private-репозиторий <https://github.com/alexrzl/larabooru> и push.
- [x] **Правки мастер-документов по ADR-0007 внесены (2026-11-13):** `spatie/laravel-medialibrary` переведена из «опционально» в обязательные — `TZ_DEVELOPER.md` 1.4.2 (плюс описание границы с `post_files`), Фаза 1 (1.1), раздел 8; `TZ_AI.md` 1.2; `docs/ai-phase-01.md` 1.2; `docs/dev-phase-01.md` 1.1. Добавлена публикация `config/media-library.php` и миграций пакета (таблица `media`).
- [x] **Правки мастер-документов по ADR-0010 внесены (2026-11-13):** `TZ_DEVELOPER.md` 4.2 — добавлен явный формат `tags_array`/`tags_string` (подчёркивания в БД, порядок по категориям, разделитель — пробел, заполняет только `UpdatePostTagsAction`); 6.2 — `normalizeName()` как приведение ввода к формату БД; обновлён `docs/dev-phase-06.md` 6.2.
- [x] **AI-Фаза 1, блок 1.1 (2026-11-13):** создан каркас `larabooru.develop/` — Laravel 13.42 + `laravel/svelte-starter-kit` (Svelte 5, Inertia 3, TS, Tailwind 4, shadcn-svelte, Fortify 1.42, Wayfinder, Pest 5.3); удалены демо-страница `pages/Welcome.svelte` и passkey-UI; **Passkeys выключены по ADR-0012** (таблица `passkeys` в миграциях сохранена, тест `PasskeysDisabledTest`); `/` рендерит `Dashboard` (тест `ExampleTest`); `AppLayout.svelte` дополнен футером.
- [x] **Проверки блока 1.1:** `npm run build` ✓ · `npm run types:check` (svelte-check) 0 ошибок · `pint --test` ✓ 56 файлов · `php artisan test` ✓ 44 passed.
- [x] **Правка ТЗ по Pest:** `TZ_AI.md` 1.2 и `docs/ai-phase-01.md` 1.2 — `pestphp/pest: ^5.0` (PHPUnit 13 как его зависимость) вместо `^4.0` / `phpunit ^12.0`.
- [x] **AI-Фаза 1, блок 1.2 (2026-11-13):** `.env`/`.env.example` (PostgreSQL, Redis, медиа-переменные, `APP_NAME=Larabooru`), `docker-compose.yml` (postgres:16 на порту **5433** + redis:7), диск `media` в `config/filesystems.php`, каталоги `storage/app/media/{originals,previews,samples,frames}`.
- [x] **Пакеты блока 1.2:** `spatie/laravel-permission` 8.5.0, `laravel/horizon` 5.51.0 (заглушки `ext-posix`/`ext-pcntl` в `config.platform`), `laravel/reverb` 1.13.0, `laravel/sanctum` 4.4.0, `intervention/image` 4.4.1, `intervention/image-laravel` 4.1.1, `pbmedia/laravel-ffmpeg` 8.9.0, `spatie/laravel-medialibrary` 11.23.13; конфиги опубликованы, миграции применены (`permission`, `media`, `personal_access_tokens`).
- [x] **БД:** локальный PostgreSQL 18.6, пользователь `raziel`, БД `larabooru_develop` и `larabooru_develop_test`; `phpunit.xml` переведён на pgsql; `database/database.sqlite` удалён.
- [x] **Проверки блока 1.2:** `php artisan migrate` ✓, `php artisan test` на PostgreSQL ✓ 44 passed (152 assertions), `npm run build` ✓, `svelte-check` 0 ошибок, `pint --test` ✓ 66 файлов; живая проверка `/` → HTTP 200 + Inertia `data-page` + компонент `Dashboard`.
- [x] **Правка ТЗ по `intervention/image-laravel`:** `^4.0` вместо `^1.0` (`TZ_DEVELOPER.md` 1.4.2, `TZ_AI.md` 1.2); в `TZ_AI.md` 1.2 добавлено примечание про заглушки `ext-posix`/`ext-pcntl` для Horizon.

- [x] **ADR-0014 применён (2026-11-13, блок 1.2):** создан `config/media.php` — единый источник лимитов и форматов (50 МБ изображение / 500 МБ видео, гость не загружает, 1 файл на пост, списки расширений из `.env`); `config/media-library.php` — `max_file_size` поднят с 10 МБ до 500 МБ; регрессионный тест `tests/Feature/MediaConfigTest.php` (3 теста). Проверка размера в `StorePostRequest` — AI-Фаза 5, `ImageFileRule`/`VideoFileRule` — Фаза 3 (разработчик), rate limiting — Фаза 9.

- [x] **AI-Фаза 1, блок 1.3 «Локализация» (2026-11-13):** `lang/en/*` опубликован, `lang/ru/{common,validation,auth,passwords,pagination}.php` + `lang/en/common.php` (в `validation.php` — все 145 правил); `config/app.php` (`ru`/fallback `en`, `available_locales`); `APP_LOCALE=ru` в `.env`/`.env.example`; `app/Http/Middleware/SetLocale.php` + регистрация перед `HandleInertiaRequests`; shared props `locale` + `translations` (плоский словарь с fallback-локалью); `resources/js/stores/locale.ts` (стор `t`, `$t('key')` в разметке), `resources/js/composables/useT.ts`, типы в `types/global.d.ts`; демонстрация в `Dashboard.svelte`.
- [x] **AI-Фаза 1 закрыта целиком.** Проверки: `php artisan test` **52 passed** (183 assertions) на PostgreSQL, `npm run build` OK, `svelte-check` 0 ошибок, `pint --test` 80 файлов, живая проверка `/` — 200 + `lang="ru"` + `locale: ru` + `common.welcome` в props.
- [x] **Фаза 1 разработчика (2026-11-13, по согласованию каждого пункта):**
  - Docker: `Dockerfile` (стадии `base` / `dev` / `prod`; в `dev` — Xdebug и Node 22 для Vite, в `prod` — OPcache и `--no-dev`), `docker-compose.yml` (app, nginx, horizon, reverb, vite, postgres:16 на 5433, redis:7), `docker/nginx/default.conf`, `docker/php/conf.d/{app,dev,opcache}.ini`, `docker/postgres/init/01-extensions.sql` (pg_trgm), `.dockerignore`, `Makefile` (+ `make` 4.4.1 локально)
  - Медиа-стек локально: ImageMagick 7.1.2-34 (winget), php_imagick 3.8.1 (нужный DLL `8.4-ts-vs17-x64` + зависимости ImageMagick рядом с `php.exe`), FFmpeg 9.0.2, ExifTool 13.61; `exif` и `imagick` включены в `php.ini`
  - **Чек-лист 1.4.6 пройден локально:** расширения, AVIF/HEIC, JPG/PNG/GIF/WebP/AVIF → WebP, mp4/webm через FFMpeg (`duration=1 s`), анимированные GIF/WebP (`isAnimated=true`, `sliceAnimation()` → 2 кадра)
  - CI: workflow лежит в **корне репозитория** (`.github/workflows/tests.yml` — GitHub Actions читает только корневой `.github`), шаги выполняются с `working-directory: larabooru.develop`; сервисы postgres:16 + redis:7, шаги Pint → PHPStan (level 7) → Pest (`--coverage --min=70`) → svelte-check → build; job сборки образа (context `larabooru.develop`, стадия prod) с push в GHCR; автодеплой staging — закомментированная заготовка (ADR-0015); `dependabot.yml` тоже в корне (composer/npm → `/larabooru.develop`)
  - Конфиги: `config/app.php` (Europe/Moscow), `config/database.php` (`sslmode`, `DB_PERSISTENT` + комментарий про PgBouncer), `config/horizon.php` (5 супервизоров: default/images/video/analytics/notifications + окружения), `config/reverb.php`, `.env.example` с блоками local/staging/prod
  - Мониторинг: Sentry (`sentry/sentry-laravel ^4.30` + `@sentry/svelte`, DSN пустые), JSON-канал логов, `/health` (`HealthController`: PG/Redis/диск/очередь, 200/503, тесты + живая проверка), Gate `viewHorizon` (роль admin, local-исключение), `User` получил `HasRoles`
  - Проверки: `php artisan test` **54 passed** (196 assertions), PHPStan level 7 — 0 ошибок, `pint --test` 84 файла, `svelte-check` 0 ошибок, `npm run build` OK, `/health` → 200 `{"status":"ok",...}`
  - ТЗ: API Intervention Image в `TZ_DEVELOPER.md` 1.4.6, ADR-0006 и ADR-0017 приведён к v4 (`decodePath()`, `encodeUsingFormat(Format::WEBP)`)
- **Тесты не должны чистить каталоги медиа целиком.** `Storage::disk('media')->deleteDirectory('originals'|'previews'|'samples')` удаляет `.gitignore`-заглушки (они в git) — чистить нужно только созданные файлы (`$post->files()->pluck('path')`). Восстановлены `originals/.gitignore`, `previews/.gitignore`, добавлен `samples/.gitignore`.
- **Клиентский Sentry выключен до появления DSN (2026-11-14).** `import '@sentry/svelte'` в dev-режиме тянул `web-vitals` из `@sentry/browser-utils`; при SPA-навигации падало `Cannot read properties of undefined (reading 'startTime')` (reportAllChanges). В `resources/js/app.ts` инициализация закомментирована (включается при `VITE_SENTRY_DSN`); серверный Sentry (`sentry/sentry-laravel`) остаётся.
- **Режимы фронтенда локально:** (а) собранные ассеты — `npm run build`, `docker compose stop vite`, удалить `public/hot` (стабильно, без HMR); (б) dev с HMR — `docker compose start vite`, дождаться `Local: http://localhost:5173/`; `public/hot` указывает на `localhost:5173`. При правке `vite.config.ts`/зависимостей Vite делает принудительную ре-оптимизацию (~1–3 мин), в это время страницы могут «висеть» (Inertia SSR ходит в Vite).
- **Медиа в Docker: права файлов и раздача (2026-11-14).** Horizon создавал файлы с umask 077 (600/700), php-fpm (www-data) их не читал → `/media/...` отдавал 404/500. Исправлено: `command: sh -c "umask 022 && php artisan horizon"` в compose + `chmod -R a+rX storage/app/media`; `MediaController` отдаёт файлы через `response()->file()` (вместо `Storage::disk()->response()`, который падал на `fpassthru(null)`). Проверено: original/preview/sample (изображение и видео) — 200 с корректными Content-Type.
- **FFmpeg/ffprobe в Docker: compose-переменные (2026-11-14).** `.env` общий для хоста и контейнера и содержит **Windows-пути** к ffmpeg; внутри контейнера это давало `ExecutableNotFoundException`. В `docker-compose.yml` для `app` и `horizon` добавлены `FFMPEG_PATH=/usr/bin/ffmpeg`, `FFPROBE_PATH=/usr/bin/ffprobe` (перекрывают `.env`). Проверено сквозной загрузкой видео: `status=active`, `files=[original,preview,sample]`, job `ProcessUploadedVideoJob` — DONE.
- **Два сервера на порту 8000 (413 при загрузке видео).** Windows разрешает слушать один порт двум процессам: `docker compose up` (nginx) и случайно оставленный `php -S 127.0.0.1:8000` от `php artisan serve`. Запросы попадали в хост-PHP с `post_max_size=8M` → Laravel отдавал 413/PostTooLargeException. Лечение: остановить `php -S` (проверка: `Get-NetTCPConnection -LocalPort 8000`; в Docker-режиме должен слушать только `wslrelay`/`com.docker.backend`). В локальном `php.ini` (WinGet PHP) подняты `upload_max_filesize=512M`, `post_max_size=512M`, `max_execution_time=300`.
- [x] **Docker-стек проверен (2026-11-13):** 7/7 сервисов подняты, `GET /` → 200 (Inertia, `lang="ru"`), `/health` → 200, Horizon running, Vite в dev-режиме (`public/hot`), миграции в контейнерной БД применены; **чек-лист 1.4.6 пройден внутри контейнера** (PHP 8.4.27; imagick/exif/fileinfo/mbstring/redis/pcntl/posix; ImageMagick 6.9.11 с AVIF/HEIC/WEBP; FFmpeg 5.1.9; ExifTool 12.57). По ходу исправлено: добавлены расширения `redis`/`pcntl`/`posix` в образ (без них падали миграции и Reverb/Horizon), Node 22 в dev-стадию (для Vite/Wayfinder), динамический резолвинг `app` в nginx (502 после пересоздания контейнера), убран двойной загрузчик Xdebug.

## Сделано: AI-Фаза 2 — детали по батчам (2026-11-14)

> Все четыре батча закрыты: **46 миграций**. Проверка каждого батча — `php artisan migrate:fresh` + сверка схемы запросами к системным каталогам PostgreSQL (`information_schema`, `pg_indexes`, `pg_constraint`, `pg_proc`, `pg_trigger`) + `php artisan test` (54 passed) + `pint --test`.

- ✅ **Батч A (пункт 2.1, 2026-11-14)** — 9 файлов в `larabooru.develop/database/migrations/`:
  - правка `0001_01_01_000000_create_users_table.php` (`locale`, `last_logged_in_at`);
  - `2026_11_14_120000_create_user_profiles_table.php` … `2026_11_14_120700_create_user_records_table.php`:
    `user_profiles`, `user_settings`, `user_blacklisted_tags` (`tags text[]` + GIN), `tag_subscriptions`,
    `ip_logs`, `bans`, `ip_bans`, `user_records`.
  - Проверки: `php artisan migrate:fresh` ✓ (16 миграций), схема сверена запросами к `information_schema`/`pg_indexes`/`pg_constraint`, `php artisan test` **54 passed** (196 assertions), `pint --test` ✓ 92 файла.
- ✅ **Батч B (пункты 2.2 + 2.3, 2026-11-14)** — 11 файлов:
  - `2026_11_14_130000_create_posts_table.php` (эталон 4.2: все 23 колонки, `tags_array text[]`, `search_vector tsvector`, CHECK `rating`/`status`, GIN на `tags_array`/`search_vector`, btree `(status, created_at DESC)`/`user_id`/`parent_id`, unique `md5`/`ulid`);
  - `…130100_create_post_files_table.php` (CHECK `type`, индекс `(post_id, type)`), `…130200_create_post_votes_table.php`, `…130300_create_favorites_table.php`, `…130400_create_post_frames_table.php`, `…130500_create_post_tag_histories_table.php` (`tags_before`/`tags_after text[]`), `…130600_create_flagged_post_details_table.php`;
  - `…130700_create_tags_table.php` (CHECK категории, GIN `search_vector`, btree `category`/`post_count DESC`), `…130800_create_post_tag_table.php` (PK на пару + индекс `tag_id`), `…130900_create_tag_aliases_table.php`, `…131000_create_tag_implications_table.php`.
  - Проверки: `php artisan migrate:fresh` ✓ (**27 миграций**), схема сверена (`information_schema`/`pg_indexes`/`pg_constraint`), FK-действия и CHECK-констрейнты подтверждены, `php artisan test` **54 passed** (196 assertions), `pint --test` ✓ 103 файла.
- ✅ **Батч C (пункты 2.4–2.7, 2026-11-14)** — 10 файлов:
  - `2026_11_14_140000_create_artists_table.php` (self-FK `alias_id`/`group_id` `SET NULL`, `updater_id` → users), `…140100_create_artist_urls_table.php`;
  - `…140200_create_comments_table.php` (+GIN `search_vector`, индекс `(post_id, created_at)`), `…140300_create_comment_fragments_table.php`, `…140400_create_forum_topics_table.php`, `…140500_create_forum_posts_table.php` (self-FK `parent_id`, +GIN);
  - `…140600_create_pools_table.php` (+GIN), `…140700_create_pool_post_table.php` (unique `(pool_id, post_id)`, `sequence`);
  - `…140800_create_notes_table.php` (CHECK `type`, GIN `search_vector` + GIN `geometry jsonb_path_ops`), `…140900_create_note_versions_table.php`.
  - Проверки: `php artisan migrate:fresh` ✓ (**37 миграций**), схема сверена (индексы, CHECK `notes.type`, FK-действия), `php artisan test` **54 passed** (196 assertions), `pint --test` ✓ 113 файлов.
- ✅ **Батч D (2.8–2.13, 2026-11-14)** — 9 файлов: `dmail_threads`, `dmails` (индекс `(to_id, has_seen)`), `moderation_actions` (полиморфные ссылки без FK), `job_tasks`, `analytics_events` (+**BRIN** `created_at`, без FK), `analytics_daily_aggregates` (unique `date+metric+dimension`), `histories` (без FK), `history_changes` (FK на histories cascade), плюс миграция `2026_11_14_150800_create_search_vector_triggers.php` — 7 функций `update_*_search_vector()` (тело `RETURN NEW`) и 7 триггеров `BEFORE INSERT OR UPDATE`. Смоук-тест: вставка поста прогоняет триггер без ошибки (`search_vector` остаётся NULL до реализации логики разработчиком на Фазе 4).
  - Проверки: `php artisan migrate:fresh` ✓ (**46 миграций**), 7 функций и 7 триггеров подтверждены в `pg_proc`/`pg_trigger`, `php artisan test` **54 passed** (196 assertions), `pint --test` ✓ 122 файла.

## В работе (не закончено!)

**Состояние на 2026-11-25 (после батча 6.4 пост-ревью):** недописанных файлов нет, рабочее дерево чистое. **Волна 6 и всё пост-ревью закрыты.**
Ветка `main` — **2 новых коммита впереди `origin/main`** (`e63e61b` — 6.4 и коммит с этим обновлением `docs/PROGRESS.md` + план); push за владельцем. Всё предыдущее (волны 1–5, 6.1–6.3 и фиксы) уже в `origin/main` (`b928777`).
Незакрытые блоки:

| Что | Чего нет / что осталось | Чей фронт |
|-----|--------------------------|-----------|
| **Dev-Фаза 0** | Один пункт — **выбор хостинга prod** (ADR-0015). Блокирует Фазу 12 | человек |
| **Dev-Фаза 11 «E2E/нагрузка»** (`docs/dev-phase-11.md`, **4 из 5 закрыты**) | ✅ `tsc --noEmit` в проверках, ✅ покрытие **91.3%**, ✅ k6 выполнен (50 WS ок; 100 RPS — предел dev-стенда), ✅ ZAP baseline (0 FAIL). **Открыт realtime:** WS и подписки работают (фикс `allowed_origins`), события до клиента не доходят — разбор внутри Reverb | AI |
| **Dev-Фаза 12 «Деплой»** (`docs/dev-phase-12.md`, 0 из 8) | prod-образ и `docker-compose.prod.yml`, nginx, Supervisor (Horizon+Reverb), бэкапы PostgreSQL и медиа, `deploy.md`, Sentry, SSL; включить job деплоя в CI | человек (хостинг) → AI |
| ~~**Пост-ревью, Волна 2** (Д9, С40, Д6, С36, С35, Н23, Н24)~~ ✅ закрыта (`54bcbd6`, `3e7ea69`) | **Д9:** `force="true"` для `APP_ENV`/`DB_*` в `phpunit.xml`, снять хардкод `APP_ENV`/`DB_DATABASE` у `app`/`horizon`/`reverb` в `docker-compose.yml`, `-e`-переопределения в `Makefile`, предупреждение в `README.md`, мёртвый `createdb` в `.github/workflows/tests.yml`. **С40:** строка `.env.example:143` (фатальная для phpdotenv), `APP_DEBUG`/`LOG_LEVEL`/`FORTIFY_EMAIL_VERIFICATION`/`sslmode`. **Д6:** `SESSION_SECURE_COOKIE` + `filter_var(...)` в `config/session.php`. **С35/С36/Н23:** README (нет `cp .env.example .env`), `MAIL_MAILER: log` в compose перебивает `.env`. **Файлы:** `phpunit.xml`, `docker-compose.yml`, `Makefile`, `README.md`, `.env.example`, `config/session.php`, `.github/workflows/tests.yml` | AI |
| ~~**Пост-ревью, Волна 3** (Д7, Д8, С1, С3, С24, С39, Н17 + nginx/PHP)~~ ✅ **закрыта 4/4 батча** (`73448a5` 3.1, `9e1ed46` 3.2, `d405fbf` 3.3, `883322e` 3.4) | **Д8:** `docker-compose.prod.yml`, `docker/php/entrypoint.sh` (ожидание БД → `migrate --force` → `storage:link` → `optimize` → публикация `public/` → `php-fpm`), `CMD`/`ENTRYPOINT` в prod-стадии, `healthcheck` у всех сервисов, явный `package:discover`, реальная стадия `assets` (prod-образ собирается из чистого клона). **Д7:** порты на loopback, `requirepass` для Redis, без `MP_SMTP_AUTH_*`. **С1/С3:** `trustProxies()` + `fastcgi_param HTTP_X_FORWARDED_FOR/-PROTO`, `trustHosts()` + `URL::forceRootUrl()`. **С24/С39/Н17:** digest/SHA-пиннинг, SBOM/provenance/smoke/Trivy в CI, Dependabot для docker. **Попутно:** С21, С25 (частично), С26 (частично), С27, С28, С29–С31, С33, С34, Н18–Н22 | AI |
| **Пост-ревью, Волна 6** (несрочные) | ✅ **закрыта целиком (4/4)** — 6.1 (`a1e2abd`: Н10, Н11, Н12, Н14, С15), 6.2 (`b1f24ea`: Н1, Н3, Н6, Н16, Н25), 6.3 (`7a1e7c1`: Н23, Н13, С22 + `webauthn-lib` 5.3.17), 6.4 (`e63e61b`: Н7, С20). Остатки С24/С25/Н18 закрыты решением (план §7) | — |
| **Хвосты вне фаз** | ~~`npm audit` (12 high)~~ — **закрыто в 6.3**: на текущем `package-lock` аудит даёт **0 уязвимостей** (историческая запись 2026-11-17 не воспроизводится; после удаления `@laravel/passkeys` удалены только он и `@simplewebauthn/browser`, прочие версии не менялись); ~~`composer audit` (6 advisories)~~ — **закрыто в 6.3** (`webauthn-lib` 5.3.17). Остаются: права медиа в Docker (0600/0700 от root → 404); флаки `SEED_WITH_MEDIA`; редирект после загрузки (сейчас `home`) | человек / разработчик |
| **Prod-образ** | ✅ **пересобран 2026-11-25** (`45c0e3f` + текущий `main`): на :8001 работают фиксы Волн 4–6.4, смоук зелёный (см. раздел «prod-образ пересобран»). Осталось для боя: домен + TLS + бэкапы (Фаза 12, ждёт хостинг) | человек → AI |
| **Снято Волной 1** | ~~404/403 для `private`-постов~~ — для `/media` теперь **404** (не раскрываем существование), на страницах остаётся 403 через `#[Authorize]` (осознанное отклонение от ADR-0020, записано в `docs/ai-phase-07.md`) | — |

**AI-Фаза 5 «API Resources и FormRequests» (`docs/ai-phase-05.md`) — ✅ закрыта 2026-11-16 (батчи A и B).** Коммиты: `6ffbbcc` (батч A), `e64579f` (батч B).

**Недописанных файлов нет:** батч B закрыт целиком — 24 класса в `larabooru.develop/app/Http/Requests/`, правило `app/Rules/NoteGeometry.php`, `tests/Feature/Api/FormRequestsTest.php` (15 тестов); проверки зелёные, чек-лист `docs/ai-phase-05.md` отмечен.

- ✅ **Батч A (5.1 Resources, 2026-11-16)** — свой JSON:API-слой (в Laravel 13 класса `JsonApiResource` нет): `app/Http/Resources/JsonApi/{JsonApiResource, JsonApiCollection, JsonApiDocument}.php` + 20 ресурсов (`User`, `UserProfile`, `Post`, `PostDetail`, `Tag`, `TagAlias`, `TagImplication`, `Artist`, `ArtistUrl`, `Comment`, `ForumTopic`, `ForumPost`, `Pool`, `PoolPost`, `Note`, `Dmail`, `DmailThread`, `JobTask`, `FlaggedPost`, `ModerationAction`); поддержка `data.type/id/attributes/relationships/links`, `included` (дедупликация), sparse fieldsets (`?fields[type]=…`), includes (`?include=…`), `Content-Type: application/vnd.api+json`. Медиа-URL — через `App\Support\Media\MediaUrl` (из `post_files`/`post_frames`, маршрут `media.show`, ADR-0019/0020). Один набор классов работает и для API v1, и для Inertia (`toArray()` — только атрибуты, TZ 10.1).
  - Тесты: `tests/Feature/Api/JsonApiResourcesTest.php` (10 тестов).
  - Проверки: **210 passed** (915 assertions), PHPStan level 7 — 0 ошибок, `pint --test` — зелёный.
- ✅ **Батч B (5.2 FormRequests, 2026-11-16)** — 24 класса в `larabooru.develop/app/Http/Requests/` (все пункты чек-листа 5.2), правило `app/Rules/NoteGeometry.php` (геометрия по 7.3 / ADR-0011: `rectangle` с `x+w <= 1`, `point`, `polygon` от 3 точек, `link`), `tests/Feature/Api/FormRequestsTest.php` (15 тестов).
  - Найдено и исправлено при ревью: `source` валидировался как `max:2048`, а колонка `posts.source` — `varchar(255)` → `max:255` в `StorePostRequest`/`UpdatePostRequest`; в тестовом helper не резолвились route-параметры в модели (маршрут без `SubstituteBindings`) и не сбрасывался `actingAs()` для «гостевых» проверок → при первом прогоне падали 12 из 15 тестов; `authorize()` правки комментария использует `comments.delete` (в ADR-0018 нет `comments.update`), ответ в форуме — `forum.create` (политики `forum_posts` нет) — обе особенности описаны в коде и в `docs/ai-phase-05.md`.
  - Удалён временный отладочный `larabooru.develop/check-columns.php` (в git не попадал).
  - Проверки: **225 passed** (1022 assertions), PHPStan level 7 — 0 ошибок, `pint --test` — 334 файла.

**Окружение:** Docker-стек не запущен; локальный PostgreSQL 18.6 (47 миграций), dev-БД засеяна тестовыми данными.
- ✅ **Блок 4.3 (кэш)** — `app/Services/Tags/RelatedTagsService.php` (`compute`/`related`/`refresh`/`invalidate`, запись в `tags.cached_related` + `cached_related_expires_at`), событие `PostTagsUpdated` + слушатель `InvalidateRelatedTagsCache` (регистрация в `AppServiceProvider::configureEvents()`), job `RecomputeRelatedTagsJob`, репозитории `app/Repositories/{Post,Tag,User}Repository.php` (ключи `post:{id}`, `tag:{id}`, `user:{id}`, `post:{id}:counters`; TTL 1 ч / 1 ч / 5 мин). Тесты: `tests/Feature/Cache/RelatedTagsCacheTest.php` (9). Проверки: **200 passed** (799 assertions), PHPStan 0, `pint --test` 283 файла.

**Блок 4.4 Фазы 4 «API поиска» — ✅ закрыт 2026-11-17 (API-часть).**

- ✅ **`POST /api/v1/posts/search`** — `larabooru.develop/app/Http/Controllers/Api/V1/PostSearchController.php` + `app/Http/Requests/Api/SearchPostsRequest.php`: `PostSearchService::searchCombined()` → детерминированный порядок `created_at DESC, id DESC` → `cursorPaginate` → `JsonApiCollection` + `PostResource`. Тесты: `tests/Feature/Api/PostSearchEndpointTest.php` (9).
- ✅ **`GET /api/v1/tags/autocomplete`** — `larabooru.develop/app/Http/Controllers/Api/V1/TagAutocompleteController.php` + `app/Http/Requests/Api/TagAutocompleteRequest.php`: `Tag::scopeSearch()` + лимит → `JsonApiCollection` + `TagResource`. Тесты: `tests/Feature/Api/TagAutocompleteEndpointTest.php` (8).
- ✅ **Каркас API** — `routes/api.php` (группа `/api/v1`, доступ по настройке `api.public_read`), `api:` в `bootstrap/app.php`, `config/api.php` и ключи в `.env.example`.
- ✅ **Контракт пагинации** — `has_more` в cursor-ветке `app/Http/Resources/JsonApi/JsonApiResource.php` (было расхождение с 7.2/ADR-0009); cursor-пагинация покрыта тестом.
- ⏳ **`larabooru.develop/resources/js/components/tags/TagInput.svelte` — перенесён в AI-Фазу 6** (решение 2026-11-17, отражено в `docs/ai-phase-06.md`): эндпоинт автодополнения для него уже готов.

**AI-Фаза 6 «Базовые Svelte-компоненты» (`docs/ai-phase-06.md`) — ✅ закрыта 2026-11-17 (батчи A, B, C).**

- ✅ **Батч A (6.1 UI-kit)** — `components/ui/`: `textarea/Textarea.svelte`, `radio/{RadioGroup,Radio}.svelte`, `tabs/{Tabs,TabsList,TabsTrigger,TabsContent}.svelte`, `pagination/Pagination.svelte`, `empty-state/EmptyState.svelte` (+`index.ts`); доработаны `button/Button.svelte` (`loading`) и `badge/Badge.svelte` (5 категорий тегов); тип `types/pagination.ts`.
- ✅ **Батч B (6.2 + доменные 6.3)** — `components/forms/FormField.svelte` (`FormError` покрыт `InputError.svelte` + проп `id`); `components/tables/{DataTable,DataTableRow}.svelte`; `components/posts/{PostCard,PostGrid}.svelte`; `components/tags/{TagPill,TagInput}.svelte`; `components/users/UserAvatar.svelte`; `components/notes/NoteOverlay.svelte`; типы `types/{tag,post,table}.ts`.
- ✅ **Батч C (приёмка)** — `resources/js/pages/Dev/UiKit.svelte` (все компоненты во всех состояниях), маршрут `GET /dev/ui-kit` в `routes/web.php` (регистрируется в `local` и в тестах; в prod отсутствует), тест `tests/Feature/DevUiKitTest.php`. **Компоненты теперь отрисованы и проверяемы** — на странице в local.
- **Покрыты существующими** (решение 2026-11-17, не дублировались): Input, Select, Checkbox, Modal≡Dialog, Dropdown, Tooltip (re-export bits-ui Root/Trigger/Provider), Spinner, Alert, Card, `layout/*` (AppHeader/AppSidebar/NavFooter + футер), FlashMessages (sonner + `lib/flash-toast.ts`).

**Хвост AI-Фазы 5:** исключения по способностям (`UpdateCommentRequest` → `comments.delete`, `StoreForumPostRequest` → `forum.create`) описаны в `docs/ai-phase-05.md`; правка ADR-0018 не требуется (матрица прав не меняется).

**Фаза 5 разработчика «Real-time» (`docs/dev-phase-05.md`) — ТЗ исправлено и AI-легальный каркас сделан 2026-11-17; серверная часть не начата.** По запросу «выполни dev-phase-05.md» задан стоп-вопрос (вся фаза — Reverb и broadcast-события, а это граница AI), затем по решению человека: «сначала правим ТЗ», потом «только AI-легальный каркас».

- ✅ **ТЗ (ADR-0021, `docs/adr/0021-realtime-event-payloads.md`)** — снято расхождение ADR-0003 п. 5 с таблицей раздела 6: эталон = **13 событий** (`PostUploaded` остаётся доменным событием аналитики, `PostProcessed` не создаётся), `broadcastAs()` не переопределяется, на публичных каналах нет broadcast для `private`-постов, каналы — базовая нотация (`presence.online` → `online`). `TZ_DEVELOPER.md` раздел 6 получил эталонную таблицу payload'ов (единственная копия), ФАЗА 5.1 приведена к 13 событиям, ADR-0003 пп. 5 и 8 помечены как уточнённые.
- ✅ **5.2 Каналы** — `larabooru.develop/routes/channels.php` (7 каналов с авторизацией: presence `online`, владелец `user.{id}` и `user.{id}.jobs`, роли `moderation.queue`/`admin.dashboard`, публичные без callback'ов) + `withBroadcasting()` в `bootstrap/app.php` (маршрут `/broadcasting/auth`, middleware `web`). Тесты: `tests/Feature/Broadcast/ChannelAuthorizationTest.php` (6).
- ✅ **5.4 частично** — `resources/js/lib/echo.ts` (Echo для Reverb из `VITE_REVERB_*`), `composables/useEcho.ts` (`subscribeEcho` + `useEcho` с автоотпиской), `composables/usePresence.ts`, `stores/notifications.ts` (счётчик DMail + тост), типы 13 событий и имена каналов в `types/events.ts`, инициализация `window.Echo` в `app.ts`, подписка на `user.{id}` в `layouts/AppLayout.svelte`; ключ `common.dmail_received` в ru/en; `laravel-echo ^2.6.3`, `pusher-js ^8.6.0`.
- ⏳ **Не начато (зона разработчика):** 13 broadcast-событий с `broadcastWith()`, троттлинг `PostScoreChanged`, `BROADCAST_CONNECTION=reverb` (driver), nginx `/app/*`, TLS, Redis pub/sub; подписки на страницах (`posts/Show`, `forum/Show`, админка) — после AI-Фазы 7 (страниц пока нет). Приёмка фазы ручная (две вкладки) и не пройдена.

**Окружение:** Docker-стек не запущен, локальный PostgreSQL 18.6 (47 миграций); dev-БД засеяна тестовыми данными.

**AI-Фаза 4** закрыта 2026-11-15. **Окружение:** Docker-стек не запущен, работаем на локальном PostgreSQL 18.6 (47 миграций).
### Журнал Фазы 3 (блоки закрыты)

- ✅ **Предусловие (2026-11-14): ADR-0019 + ADR-0020.** Границы Media Library ↔ `post_files` (вариант A) и видимость постов: миграция `2026_11_14_160000_add_visibility_to_posts_table` (`posts.visibility` + CHECK + индекс `(visibility, status)`), константы `Post::VISIBILITY_*`, `Post::scopeListed()`, `PostPolicy::view()` (private — автор/стафф), фабричные состояния `unlisted()`/`private()`, ТЗ 4.2 дополнено.
  - Проверки: **135 passed** (505 assertions), PHPStan 0, `pint --test` 228 файлов, `migrate:fresh --seed` ✓.
- ✅ **Блок 3.1 (2026-11-14)** — сервисы и интеграция Media Library:
  - `app/Services/Media/MediaPathGenerator.php` (`originals/{Y}/{m}/`, `frames/{md5}/`, `previews/{md5}/`, `responsive/`) + `config/media-library.php` (диск `media`, кастомный PathGenerator);
  - `Post` теперь `implements HasMedia` + `InteractsWithMedia`: коллекции `original` (singleFile) / `frames`, конверсии `preview` 200×200 и `sample` 1500×1500 (WebP, `nonQueued`);
  - `Services/ImageProcessing/ImageService.php` — `process()` → `ImageData`, `extractFrames()` (WebP-кадры), `generateAnimatedSample()`; `VideoService.php` — `process()` → `VideoData`, `generateThumbnail()`, `transcodeToWebm()`; `Formats/WebmVp9Format` (VP9, CRF 32, 720p, `-an`);
  - DTO `App/DTO/{ImageData,VideoData}.php`; правила `App/Rules/{ImageFileRule,VideoFileRule}.php`;
  - тесты `tests/Feature/Media/{ImageServiceTest,MediaPathTest,VideoFormatTest}.php` (6).
  - Проверки: **141 passed** (536 assertions), PHPStan 0, `pint --test` 239 файлов.
- ✅ **Блок 3.2 (2026-11-14)** — очередь и обработка загрузок:
  - `Jobs/ProcessUploadedPostJob` (очередь `images`, `#[Tries(3)]`/`#[MaxExceptions(3)]`/`#[Backoff([10,30,60])]`): ImageService → оригинал + конверсии → `post_files` → поля поста → кадры анимации (`post_frames` + коллекция `frames`);
  - `Jobs/ProcessUploadedVideoJob` (`video`): VideoService → original/preview (кадр)/sample (WebM); кадр для коротких видео — с `duration/2`;
  - `Jobs/RegeneratePreviewsJob` (копия оригинала → очистка коллекций → повторная обработка), трейт `Jobs/Concerns/WritesPostFiles`;
  - `Services/Media/JobFailureReporter` + `Notifications/JobFailedNotification` (уведомление админов, `job_tasks.status = failed`);
  - тесты `tests/Feature/Media/{ProcessUploadedJobTest,JobFailureReporterTest}.php` (5).
  - Проверки: **146 passed** (557 assertions), PHPStan 0, `pint --test` 246 файлов.
  - **Важно:** дедуп по MD5 сводится к уникальному `posts.md5` (дубликат отклонит `CreatePostAction`, Фаза 6); ветка «переиспользовать физический файл» в job не нужна — уточнение записано в ADR-0019.
- ✅ **Блок 3.3 (2026-11-14)** — хранение и раздача:
  - `Contracts/MediaStorage` + `Services/Media/{LocalMediaStorage,S3MediaStorage}` (биндинг в `AppServiceProvider`, S3 — заготовка);
  - `Http/Controllers/MediaController` + маршрут `GET /media/{path}`: `public`/`unlisted` — всем, `private` — автор/стафф (иначе 404), кэш `immutable` для публичных; файл сопоставляется с постом через `post_files.path` / `post_frames.file_path`;
  - дедуп по MD5 — за счёт уникального `posts.md5` (дубликат отклонит `CreatePostAction`, Фаза 6);
  - тесты `tests/Feature/Media/MediaEndpointTest.php` (6).
  - Проверки: **152 passed** (566 assertions), PHPStan 0, `pint --test` — зелёный.
- ✅ **Блок 3.4 (2026-11-14)** — Inertia-загрузка:
  - `resources/js/pages/posts/Create.svelte` (HTML5 drag&drop, превью, теги/источник/рейтинг/видимость, `form.progress`), `resources/js/components/posts/UploadZone.svelte`;
  - `PostController` (`create`/`store`): валидация `ImageFileRule`/`VideoFileRule` + лимиты 50/500 МБ, проверка дубликата по MD5, временный файл на диск `media`, `ProcessUploadedPostJob`;
  - маршруты `posts.create`/`posts.store` (auth+verified), ключи `common.upload_*` + `tags/source/rating/visibility`;
  - тесты `tests/Feature/Media/{PostUploadTest,ImageFormatsUploadTest}.php` (6).
  - Проверки: **158 passed** (603 assertions), PHPStan 0, `pint --test` 255 файлов, `svelte-check` 0/0, `npm run build` OK.
  - **Ограничение окружения:** локальный `php_imagick` падает при кодировании AVIF (heap corruption) — AVIF исключён из автотеста, поддержка подтверждена чек-листом 1.4.6 и в Docker-образе.

**Фаза 2 разработчика и AI-Фаза 3 — закрыты** (см. журналы ниже).

### Журнал AI-Фазы 3 (все батчи закрыты)

- ✅ **Батч A (2026-11-14)** — инфраструктура + 8 моделей пользователей/доступа: трейт `app/Models/Concerns/HasPublicUlid.php`, каст `app/Casts/PostgresArray.php` (нативный `text[]`), модели `UserProfile`, `UserSetting`, `UserBlacklistedTag`, `TagSubscription`, `IpLog`, `Ban`, `IpBan`, `UserRecord` + связи в `User` (profile, settings, blacklistedTags, tagSubscriptions, ipLogs, bans, records); 8 фабрик в `database/factories/`; тесты `tests/Feature/Models/UserModelsTest.php` (8).
  - Проверки: 86 passed (333 assertions), PHPStan 0, `pint --test` 152 файла.
- ✅ **Батч B (2026-11-14)** — посты, медиа и теги: `Post` (SoftDeletes, `HasPublicUlid`, `tags_array` через `PostgresArray`, скоупы `active`/`flagged`/`pending`), `PostFile` (константы type), `PostVote`, `Favorite`, `PostFrame` (без timestamps), `PostTagHistory` (массивы before/after), `FlaggedPostDetail`, `Tag` (`scopeByCategory` + заглушка `scopeSearch`), `TagAlias`, `TagImplication`; `User::posts()` и `User::favorites()`; 10 фабрик; псевдокод `docs/pseudocode/Tag/search.md`; тесты `tests/Feature/Models/PostModelsTest.php` (14).
  - Проверки: **100 passed** (376 assertions), PHPStan 0, `pint --test` 173 файла.
- ✅ **Батч C (2026-11-14)** — художники, комментарии/форум, пулы, заметки: `Artist` (self-связи `alias`/`group`, `updater`, `urls`), `ArtistUrl`, `Comment` (+`fragments`), `CommentFragment`, `ForumTopic` (+`posts`), `ForumPost` (self-связь `parent`/`children`), `Pool` (+`posts()` с `orderBy('pool_post.sequence')`), `PoolPost` (pivot-модель с `$incrementing = true`), `Note` (константы типов, `geometry` jsonb), `NoteVersion`; `Post::comments/notes/pools`, `User::comments()`; 10 фабрик; тесты `tests/Feature/Models/CommunityModelsTest.php` (9).
  - Проверки: **109 passed** (414 assertions), PHPStan 0, `pint --test` 194 файла.
- ✅ **Батч D (2026-11-14)** — DMail, модерация, задачи, аналитика, история: `DmailThread` (+`dmails`), `Dmail` (`sender`/`recipient`, `thread`), `ModerationAction` (полиморфный `subject`, `actor`), `JobTask` (константы `STATUS_PENDING`/`STATUS_FAILED`, `progress`/`data`), `AnalyticsEvent` (`properties` jsonb), `AnalyticsDailyAggregate` (`date` cast), `History` (полиморфный `groupBy`, `changes()`), `HistoryChange`; `User::dmailsSent/dmailsReceived`; 8 фабрик; **morph map** в `AppServiceProvider` (в БД хранятся имена таблиц: `posts`, `comments`, …); тесты `tests/Feature/Models/AdminModelsTest.php` (8).
  - Проверки: **117 passed** (444 assertions), PHPStan 0, `pint --test` 211 файлов.

### Журнал Фазы 2 разработчика (блоки 2.1–2.3 закрыты)

- ✅ **Блок 2.1 «Аутентификация» (2026-11-14)**: email-верификация через `FORTIFY_EMAIL_VERIFICATION` (local off / staging-prod on, ADR-0013) + `User::hasVerifiedEmail()`; лимитеры `register` и `forgot` 3/час по IP (Fortify их не имеет) + `App\Http\Middleware\ThrottleAuthRoutes`; `App\Http\Middleware\EnsureUserIsNotBanned` (alias `not-banned`, web-группа); слушатель `App\Listeners\LogUserLoginIp` (`ip_logs` + `users.last_logged_in_at`); `HasApiTokens` у `User`; тексты `common.account_banned`; тесты `tests/Feature/Auth/{AuthRateLimitTest,BannedUserTest,LoginIpLogTest,EmailVerificationConfigTest}.php`.
  - Проверки: 58 passed, 9 skipped (тесты email-верификации: на тот момент фича была выключена; в блоке 2.3 схема изменена → 78 passed / 0 skipped), PHPStan 0 ошибок, `pint --test` 129 файлов.
- ✅ **Блок 2.2 «RBAC» (2026-11-14)**: `database/seeders/RoleAndPermissionSeeder.php` — 41 разрешение, роли `user` (25) / `moderator` (38) / `admin` (41), идемпотентно, сброс кэша spatie; полная матрица — **ADR-0018** (`docs/adr/0018-permissions-matrix.md`); гостевые view-гейты в `app/Providers/AuthServiceProvider.php` (5 abilities); alias-ы `role`/`permission`/`role_or_permission` в `bootstrap/app.php` (Laravel 11+ требует ручной регистрации); `DatabaseSeeder` идемпотентен, локально тестовый юзер — `admin`; тесты `tests/Feature/Auth/RbacTest.php` (8).
  - Проверки: `php artisan db:seed` вживую (3 роли, 41 разрешение, 25/38/41, повторный запуск не дублирует), 66 passed / 10 skipped, PHPStan 0 ошибок, `pint --test` 132 файла.
  - **Отложено:** Policies (12 штук) и `#[Authorize]` — сразу после AI-Фазы 3 (нужны модели); согласовано.
- ✅ **Блок 2.3 «Интеграция с Inertia» (2026-11-14)**: `HandleInertiaRequests` отдаёт `auth.user {id, name, email, avatar, permissions, roles}` и `flash {success, error, info}` (10.2); `resources/js/composables/useAuth.ts` (`user/isAuthenticated/can/hasRole`), типы `types/auth.ts` + `flash` в `types/global.d.ts`; `lib/flash-toast.ts` слушает и prop, и flash-события Inertia; `tests/Feature/SharedPropsTest.php` (3); `ProfileController::edit` отдаёт `emailVerified`, `Profile.svelte` больше не читает `auth.user.email_verified_at`.
  - По ходу: email-верификация — **фича Fortify включена всегда** (маршруты/UI/Wayfinder), требование подтверждения — по ключу `fortify.enforce_email_verification` (`FORTIFY_EMAIL_VERIFICATION`); в `phpunit.xml` `true` → все тесты верификации выполняются (78 passed, 0 skipped).
  - Проверки: 78 passed (308 assertions), PHPStan 0, `pint --test` 133 файла, `svelte-check` 0 ошибок, `npm run build` OK.
  - ⏳ **Осталось в Фазе 2:** ~~Policies (12) и `#[Authorize]`~~ — **сделано 2026-11-14**:
- ✅ **Policies + `#[Authorize]` (2026-11-14)**: 12 политик в `app/Policies/` (`Post`, `Comment`, `Tag`, `TagAlias`, `TagImplication`, `Artist`, `Pool`, `Note`, `Dmail`, `ForumTopic`, `User`, `Analytics`) + трейт `Concerns\ChecksRoles`; `AnalyticsPolicy` зарегистрирована через `Gate::policy`; атрибут `#[Authorize]` проверен фикстурой `tests/Fixtures/AuthorizedPostController.php` (owner 200 / stranger 403 / guest → login).
  - Проверки: **132 passed** (495 assertions), PHPStan 0, `pint --test` 227 файлов. **Фаза 2 разработчика закрыта.**

Открытые решения (не блокируют):

- [ ] **Dependabot PR:** обновление `github-actions` (CI зелёный) и npm-пакетов — мержить или закрыть?
- [x] ~~**Стоп-вопрос перед Фазой 3** (медиа): граница `spatie/laravel-medialibrary` ↔ `post_files`~~ — **решено 2026-11-14: ADR-0019** (вариант A: коллекции на `Post`, превью/сэмпл — конверсии пакета, кадры/видео — сервисы, путь только в `post_files.path`, кастомный `PathGenerator`)
- [x] ~~Docker-стек не запущен~~ — **поднимался 2026-11-18** (7/7, Docker Desktop / Engine 29.9.3) для живой проверки real-time и **остановлен** в конце дня (`make down` + `docker desktop stop`) — при необходимости `make up`.

## Следующие шаги

1. **Пост-ревью, Волна 5 — ✅ закрыта 2/2 батча** (`f7c6bd1`, `b761e67`): лимиты Imagick и свой `policy.xml` (С16), валидация изображения по заголовку без декодирования в FPM (С16), кадры без передекодирования (С17), `strip` EXIF в производных (Н9), лимиты видео 900 с / 4096 px через ffprobe (С18), `retry_after` 1860 > Horizon (С32), переписан `RegeneratePreviewsJob` + команда (Н8), `pg_trgm` — один источник (С38). Приёмка: см. раздел Волны 5. **Перепроверено 2026-11-25:** dev-образ пересобран, `policy.xml` действует; попутно найден и убран лимит `time` (`c7aced9`) — он копился на процесс и убивал долгоживущие воркеры.
2. **Пост-ревью, Волна 6 — ✅ закрыта целиком (4/4)**: 6.1 (`a1e2abd`), 6.2 (`b1f24ea`), 6.3 (`7a1e7c1`), 6.4 (`e63e61b`). Все 74 замечания ревью закрыты либо отложены с обоснованием (план §7). **Следующее по плану — не замечания ревью, а Фазы 11–12.**
3. **Решение по хостингу prod** (Dev-Фаза 0 → ADR-0015) — без него Фаза 12 не начинается. Варианты: VPS + Docker Compose (рекомендуется: prod-контур уже собран и проверен), PaaS с managed PostgreSQL/Redis, Kubernetes (только если кластер уже есть).
4. **Dev-Фаза 12 «Production deployment»** — после решения по хостингу: бэкапы PostgreSQL и медиа, Sentry + алерты, SSL, SSO/staging-идентичность, включение job деплоя в `.github/workflows/tests.yml` (сейчас закомментирован с пометкой ADR-0015).
5. **Остатки частично закрытых замечаний** — С21, С22, С25–С28, С31, Н18, Н22, Н25: часть уже сделана в волнах 3–5, остальное — по мере сил (см. §2 плана).
6. **Кандидат (не из ревью):** `SetLocale` + `locale` в `UserFactory` — после починки можно включить `PREVENT_LAZY_LOADING=true` в тестах (сейчас строгий режим выключен, N+1 проверяет только `LazyLoadingTest`).
7. **Dev-Фаза 11 «E2E и нагрузка»** — **4 из 5 закрыты** (`tsc --noEmit`, покрытие 91.3%, k6, ZAP baseline). Остался **real-time**: WS и подписки работают (после фикса `allowed_origins`), но события не доходят до клиента — разбор внутри Reverb (см. раздел «Dev-Фаза 11»). Среда: для E2E нужен быстрый стенд (Xdebug off, `opcache.validate_timestamps=0`).
8. **Хвосты:** `npm audit` (12 high), права медиа в Docker (`permissions` в `config/filesystems.php` или запуск Horizon от `www-data`), флаки `SEED_WITH_MEDIA`, редирект после загрузки (сейчас `home`).
9. **AI-очередь пуста** — новых AI-фаз нет; дальше зоны разработчика (Dev-11, Dev-12) и решения человека.

## Принятые решения (не менять без ADR)

| Решение                                                              | Где зафиксировано                                    |
|----------------------------------------------------------------------|------------------------------------------------------|
| Схема БД PostgreSQL 16 — по разделу 4 без изменений                  | `docs/adr/0001-database-schema.md`                   |
| RBAC: `spatie/laravel-permission`, роли `guest/user/moderator/admin` | `docs/adr/0002-rbac-roles-and-permissions.md`        |
| Real-time: Laravel Reverb + Redis pub/sub; каналы/события раздела 6  | `docs/adr/0003-realtime-reverb.md`                   |
| Поиск: PostgreSQL `tsvector` + GIN + триггеры; внешних движков нет   | `docs/adr/0004-search-tsvector.md`                   |
| Хранение файлов: локальный диск `media` + интерфейс под S3           | `docs/adr/0005-file-storage-local-disk.md`           |
| Медиа-стек: Intervention Image v4 (Imagick) + Laravel FFMpeg v8      | `docs/adr/0006-media-stack-imagick-ffmpeg.md`        |
| `spatie/laravel-medialibrary` — **нужна** (не «опционально»)         | `docs/adr/0007-spatie-media-library.md`              |
| Видео-посты на старте: WebM + MP4                                    | `docs/adr/0008-video-posts.md`                       |
| API v1: JSON:API + cursor-пагинация                                  | `docs/adr/0009-api-jsonapi-cursor-pagination.md`     |
| Теги: в БД подчёркивания, порядок по категориям, разделитель — пробел | `docs/adr/0010-post-tags-format.md`                  |
| Геометрия заметок: 4 типа, координаты 0..1                            | `docs/adr/0011-notes-geometry-format.md`             |
| Passkeys: таблица в миграциях сейчас, включение позже                 | `docs/adr/0012-passkeys.md`                          |
| Открытая регистрация · гость только читает · 2FA опционально          | `docs/adr/0013-auth-policy.md`                       |
| Лимиты загрузки: 50 МБ изображение / 500 МБ видео, одинаково для ролей | `docs/adr/0014-upload-limits.md`                     |
| Окружения: local / staging / prod; хостинг — отложен до Фазы 12        | `docs/adr/0015-environments-and-hosting.md`          |
| Email: SMTP, на local — `log`/Mailpit                                 | `docs/adr/0016-email-provider.md`                    |
| `docs/props-contract.md` как есть + формат псевдокода (раздел 11)     | `docs/adr/0017-ai-docs-conventions.md`               |
| Полная матрица разрешений (41) по ролям                              | `docs/adr/0018-permissions-matrix.md`                |
| Медиа: коллекции на `Post`, превью/сэмпл — конверсии пакета, путь только в `post_files` | `docs/adr/0019-media-library-boundary.md`            |
| Видимость поста: `public`/`unlisted`/`private` (private — автор и стафф, остальным 404) | `docs/adr/0020-post-visibility.md`                   |

## Открытые вопросы к человеку

1. ~~**Граница Media Library ↔ `post_files`**~~ — **решено 2026-11-14, ADR-0019** (вариант A).
2. **Хостинг prod** (VPS / bare-metal / cloud) — нужен до Фазы 12 (ADR-0015).
3. ~~**Русский полнотекст:** словарь `russian` в `update_post_search_vector()`~~ — **решено 2026-11-15 на Фазе 4:** `simple` для тегов и латиницы (`tags_string`, `source`, `tags.name`), `russian` для русских текстов (комментарии, форум, пулы, заметки) — см. `docs/dev-phase-04.md` 4.1.
4. **Версия PostgreSQL:** локально 18.6, в `docker-compose.yml` — `postgres:16` (по ТЗ). Оставляем так или выравниваем?
5. ~~**`npm audit`: 12 high severity** после установки `laravel-echo`/`pusher-js` (2026-11-17) — разбираться сейчас (и как) или отложить?~~ — **снято 2026-11-25:** на текущем `package-lock` `npm audit` даёт 0 (перепроверка в батче 6.3).
6. **404 или 403 для `private`-постов** (батч A): ADR-0020 требует 404 для посторонних, `PostPolicy::view()` даёт 403. **Частично решено Волной 1:** `/media/{path}` теперь отдаёт 404 (не раскрывает существование), на страницах остаётся 403 через `#[Authorize]`. Править политики на `Response::denyAsNotFound()` (зона разработчика) или оставляем как есть?
7. **Редирект после загрузки поста** (батч A): сейчас `home` (так фиксируют 6 медиа-тестов Фазы 3), хотя страница поста уже есть. Меняем на `posts.show` (правка 6 тестов) или оставляем?
8. **Права медиа в Docker** (2026-11-19): диск `media` пишет файлы `0600`/каталоги `0700` от root, php-fpm работает от `www-data` → 404 на картинки. Обход — `chown -R www-data:www-data storage/app/media`. Постоянное решение — `permissions => ['file' => 0644, 'dir' => 0755]` в `config/filesystems.php` или Horizon от `www-data`; это медиа-конфиг, зона разработчика.
9. **Сидер с медиа бывает нестабилен:** `SEED_TEST_DATA=true SEED_WITH_MEDIA=true php artisan migrate:fresh --seed` упал в `seedPosts` (factory), повторный запуск без `--seed` прошёл. Причину не искал (dev-сидер, повторный запуск решает).
10. **Видимость `pending`/`flagged` для автора** (Волна 1, батч 1.2): сейчас такой пост видит **только стафф** — автор получает 403 на странице поста, хотя `update`/`edit` ему доступны (это буквальное прочтение С9 ревью). Оставляем «только стафф» или пускаем автора (одна строка в `PostPolicy::view()`)?
11. **`pending`/`flagged` в API** (`Api/V1/PostController::show`): эндпоинт требует `status=active && visibility=public` даже для автора — жёстче ADR-0020. Выравнивать с веб-политикой или оставляем «API видит только публичное»?

## Как продолжить

Открывать новую сессию **в папке `D:\Work folder\Orphen\AI Projects\larabooru\`** (не в родительской `AI Projects`), иначе `AGENTS.md` и `docs/` не подхватятся.

Скопировать в новую сессию:

```text
Прочитай AGENTS.md и docs/PROGRESS.md.
Продолжаем с раздела «Следующие шаги». Сначала покажи план.
```

Если нужен локальный стенд: `cd larabooru.develop && make up` (или `docker compose up -d`) — приложение на <http://localhost:8000>; остановить — `make down`.

Перед завершением вечера: обновить этот файл, отметить чек-лист фазы, сделать `git commit` и `git push` (репозиторий `origin` = <https://github.com/alexrzl/larabooru>).

## Заметки по окружению (Windows, локальная машина)

- **Тесты запускать в контейнере; Д9 исправлен (2026-11-24).** `php artisan test` в контейнере (`docker compose exec app php artisan test` или `make test`) идёт в `APP_ENV=testing` и по БД `larabooru_develop_test` — dev-данные не затрагиваются, `-e`-переопределения больше не нужны. Механика: `phpunit.xml` форсирует значения и дублирует их блоком `<server>`, потому что PHPUnit с `force="true"` пишет только `putenv()`/`$_ENV`, а Laravel читает `$_SERVER` первым (его заполняет окружение контейнера: `APP_ENV=local`, redis-драйверы). Страж — `tests/Feature/TestingEnvironmentTest.php`: если блок `<server>` убрать, тесты упадут. **Локальный прогон на хосте** покрывает всё, кроме медиа-тестов: они пишут в `sys_get_temp_dir()`, а в песочнице этот каталог не writable (`FileNotWritableException`) — медиа-часть проверяется в контейнере.
  ```bash
  docker compose exec -T app php artisan test        # полный прогон, 636 passed (2026-11-25)
  ```
  При запуске в фоне из PowerShell пишите весь вывод в файл (`*> log.txt`): пайп через `Select-String` съедает список падений, а `[exit code: 1]` в отчёте — артефакт stderr (git/npm/rolldown пишут предупреждения в stderr); истинный код проверяйте через `sh -lc '... ; echo $?'`.
- **Docker-стек (2026-11-24):** Docker Desktop работает, `docker compose` из Windows видит стек (`laraboorudevelop-*`). Все порты — только на loopback (`127.0.0.1`); Redis с паролем `REDIS_PASSWORD` (`larabooru-local-redis`); контейнерная БД — на `${DB_PORT_HOST:-5433}` (локально 5434: 5433 занят вторым хостовым PostgreSQL); контейнерные креды БД — `POSTGRES_USER`/`POSTGRES_PASSWORD` (не `DB_USERNAME`/`DB_PASSWORD` — те для запуска на хосте). Явных `container_name` больше нет, имена вида `laraboorudevelop-postgres-1`.
- **Prod-контур (2026-11-24):** `docker compose --env-file .env.production -f docker-compose.prod.yml up -d` → отдельный проект `larabooru-prod` на <http://localhost:8001>; `.env.production` — локальный (в git не попадает), шаблон `.env.production.example`, runbook `docs/deploy.md`.
- **Фронтенд-маршруты Wayfinder — относительные (2026-11-24, вне ревью).** Симптом: на prod-стенде (`:8001`) кнопка «Войти» ничего не делала. Причина: `URL::forceRootUrl()` (фикс С3) во время `wayfinder:generate` подставлял `APP_URL` из `.env.example` (`http://localhost:8000`) — Wayfinder зашивал абсолютные URL в JS-бандл, и формы уходили на `:8000` (другой origin, к тому же dev-стенд). Лечение: `AppServiceProvider::configureUrls()` пропускает `forceRootUrl` при генерации Wayfinder (`isWayfinderGeneration()`), поэтому маршруты в бандле относительные (`/login`), а браузер шлёт их на свой origin. Runtime и очереди по-прежнему получают `APP_URL`. После правки: `:8000` в бандле — 0, вход end-to-end на обоих стендах, 614 passed.
- **Ссылки на пост со страниц модерации — по `post_ulid` (2026-11-24, вне ревью).** Симптом: в списке модерации комментариев ссылка на пост вела на `/posts/50` → 404. Причина: `CommentResource`/`NoteResource` отдавали только числовой `post_id`, а маршрут поста — `/posts/{post:ulid}`; числовой id он не принимает. В списке заметок было хуже: ссылка собиралась из `note.ulid` (ULID самой заметки), а не поста. Лечение: ресурсы получили `post_ulid` (отдаётся, только когда связь `post` загружена — контроллеры уже делают `with(['user','post'])`), `Comments/Index` и `Notes/Index` строят ссылку по нему, `CommentItem` в `posts/Show.svelte` берёт `post_ulid` из payload `CommentPosted`. Проверено: dev — 50 строк с `post_ulid`, `/posts/{ulid}` → 200, `/posts/50` → 404; 614 passed, svelte-check 0, Pint/PHPStan чисто.
- **Vite в WSL не видит правки на `D:\`** (2026-11-21): dev-сервер запускается в WSL (на 5173 слушает `wslrelay`), проект лежит на Windows-диске (`/mnt/d`), inotify через 9p не работает → Vite отдаёт закэшированные модули, и браузер показывает **старую страницу**, хотя файл на диске уже правильный. В `vite.config.ts` добавлено `server.watch.usePolling: true` для WSL (определяется по `/proc/version`), после правки конфига dev-сервер надо перезапустить один раз. Проверка: `curl "http://localhost:5173/resources/js/<файл>?t=1"` отдаёт новый код, обычный URL — старый.
- **Docker-стек тоже живёт в WSL** (2026-11-21, *историческая заметка: тогда стек поднимался в WSL вручную; сейчас используется Docker Desktop и `docker compose` из Windows*): `wsl -e docker ps` показывает `laraboorudevelop-*`; **Windows-овый `docker.exe` его не видит** (идёт в npipe Docker Desktop, а демон — в WSL). Приложение на `localhost:8000` — это nginx из стека, БД — **контейнерный** PostgreSQL (не тот, что на хосте в 5432). Поэтому данные, созданные Windows-овым `php artisan`/скриптами, приложению **не видны**: миграции и сиды выполнять через `docker compose exec`.
  - Симптом, который это вызвал: логин тестового пользователя давал «Неверный e-mail или пароль», хотя в Windows-БД пароль верный.
  - Если правки «не доезжают» до браузера — сначала проверьте это, а не ищите ошибку в коде. Также напоминание: `public/hot` включает режим dev-сервера, `public/build` — собранные ассеты (см. пункт про пустую страницу выше).

- Установлены: Git 2.56, GitHub CLI 2.104 (вход `alexrzl`), Composer 2.11, PHP 8.4.27 (winget), Node 26 + npm, Laravel Installer 5.33, Docker Desktop 4.99.0 (Engine 29.9.3, **работает**), `make` 4.4.1 (ezwinports).
- `git`/`gh` не видны в PATH процессов DSH — использовать полные пути или обновлять `$env:Path` из Machine + User.
- **`npm run build`, `npm install`, `pint`, `composer` требуют расширенного доступа** (пишут временные файлы вне рабочей папки) — в песочнице падают с ошибкой temp-файла. То же касается 10 Media-тестов: они пишут в `sys_get_temp_dir()`, а в режиме `workspace-write` временный каталог DSH не writable (в ACL рабочей папки есть DENY-запись песочницы) → `FileNotWritableException`, и `svelte-check`/`npm run build` (тот же temp). Итог прогона в песочнице: 215 passed / 10 failed (только Media); с расширенным доступом — **248 passed**. Подмена `TMP`/`TEMP` на каталог внутри проекта проблему не снимает.
- **Real-time локально (2026-11-18):** в локальном `.env` выставлены `BROADCAST_CONNECTION=reverb` и `VITE_REVERB_*`; Reverb работает в Docker-стеке (порт 8080), nginx проксирует `/app/*`. Проверка маршрута авторизации: `php artisan route:list --path=broadcasting` → `GET|POST /broadcasting/auth` (гостю 403).
- **Локальный доступ через Docker (проверено 2026-11-19):** `make up` → <http://localhost:8000> (`127.0.0.1:8000` тоже). Контейнерная БД отдельная (порт 5433, том Docker) — засеять: `docker compose exec -T -e SEED_TEST_DATA=true -e SEED_WITH_MEDIA=true app php artisan migrate:fresh --seed` (50 постов с настоящими файлами, 10 пользователей, 5 пулов) или аддитивно `docker compose exec -T app php artisan db:seed --class=TestDataSeeder`.
  - Учётки (пароль у всех **`password`**, проверено `Hash::check`): `test@example.com` — admin, `matvej.nesterov@example.org` — admin, `pnikiforova@example.com` и `evgenia27@example.net` — moderator, остальные — user. Посты: `/posts`, конкретный пост `/posts/{ulid}`.
  - **Грабли: медиа-файлы отдавали 404 в Docker.** Диск `media` (`config/filesystems.php`: `visibility => private`) создаёт файлы `0600` и каталоги `0700` от **root** (их пишет Horizon/сидер), а php-fpm работает от `www-data` → `MediaStorage::exists()` = false → 404 от `MediaController`. Обход: `docker compose exec -T -u root app sh -c "chown -R www-data:www-data storage/app/media && chmod -R u+rwX,go+rX storage/app/media"`. **Постоянное решение — зона разработчика:** добавить `permissions => ['file' => 0644, 'dir' => 0755]` в диск `media` (или запускать Horizon от `www-data`), иначе после каждого сида/новой загрузки права снова ломаются.
  - **Очередь в Docker:** compose переопределяет `QUEUE_CONNECTION/SESSION_DRIVER/CACHE_STORE` на `redis`, `BROADCAST_CONNECTION` на `reverb` → Horizon обрабатывает очереди сам, ручной `queue:work` нужен только при запуске на хосте.
- **Живой смоук события без браузера (проверено 2026-11-18):** сырой WebSocket-клиент на `ws://127.0.0.1:8080/app/{key}?protocol=7` подписывается на `post.{ulid}` и получает событие — так проверяется вся цепочка app → очередь → Reverb → клиент, без ручных двух вкладок.
- **`npm audit` после установки `laravel-echo`/`pusher-js` (2026-11-17) сообщает 12 high severity.** Автоматический `npm audit fix` не запускали (риск поломки сборки) — разобраться отдельно.
- Локальный PostgreSQL **18.6** слушает `127.0.0.1:5432`: пользователь `raziel`, БД `larabooru_develop` и `larabooru_develop_test`; пароль — только в `.env` (в git не попадает).
- PHP (winget): включены `ext-exif` и `ext-imagick` (php_imagick 3.8.1), локально поставлены ImageMagick 7.1.2-34, FFmpeg 9.0.2, ExifTool 13.61 — подробности ниже.
- Horizon на Windows ставится только с заглушками `config.platform` (`ext-posix`, `ext-pcntl`) и локально не запускается — работает в Docker/Linux.
- `IMAGE_DRIVER` в `.env` — алиас (`imagick`); маппинг в FQCN класса драйвера живёт в `config/intervention-image.php` (Intervention Image v4 не принимает строку).
- `composer run dev` поднимает 4 процесса: `artisan serve` (8000), `npm run dev` (Vite+, 5173), `reverb:start` (8080) и `horizon`. **Horizon локально падает** — «The PHP Redis extension is not installed» (нет `phpredis`; на Windows Horizon всё равно не работает). Это ожидаемо и не мешает разработке до Фазы 5.
- Медиа-стек локально: ImageMagick 7.1.2-34 (CLI, winget) + php_imagick 3.8.1 (PHP-расширение). Для расширения понадобился DLL `php_imagick-3.8.1-8.4-ts-vs17-x64.zip` из PECL (PHP — **ZTS**), а его зависимости ImageMagick пришлось положить **рядом с `php.exe`** (в `ext/` PHP их не ищет). `exif` и `imagick` включены в `php.ini`.
- `make` 4.4.1 установлен (`winget install ezwinports.make`); цели — `make up/migrate/test/pint/stan/pg-extensions`.
- FFmpeg пути локально в `.env` (`FFMPEG_PATH`/`FFPROBE_PATH` → Windows-пути winget-сборки), в `.env.example`/Docker — `/usr/bin/ffmpeg`.
- Docker Desktop установлен и **работает** (Desktop 4.99.0, Engine 29.9.3, WSL2 Ubuntu-24.04). Стек поднят: `postgres:16` (5433), `redis:7` (6379), `app` (php-fpm), `nginx` (8000), `horizon` (running), `reverb` (8080), `vite` (5173). Остановка — `make down` / `docker compose down`.
- **Образ `larabooru-app:dev`** (~1.3 ГБ) содержит PHP 8.4 + Node 22 (для Vite), imagemagick/ffmpeg/libvips/exiftool и расширения `imagick`, `exif`, `fileinfo`, `mbstring`, `gd`, `intl`, `pdo_pgsql`, `zip`, `opcache`, **`redis`**, **`pcntl`**, **`posix`**, Xdebug (dev).
- **nginx в Docker** использует `resolver 127.0.0.11` + переменную `$app_upstream`: статический `fastcgi_pass app:9000` даёт 502 после пересоздания контейнера `app`.
- **Vite в контейнере** работает в том же dev-образе (Wayfinder-плагину нужен PHP); `node_modules` — анонимный том, чтобы не затирать Windows-зависимости.
- **ImageMagick в контейнере — 6.9.x** (Debian), AVIF/HEIC/WEBP поддерживаются через делегаты libavif/libheif; на Windows-хосте — ImageMagick 7.1.x.
- **Reverb:** при пустых `REVERB_APP_ID`/`REVERB_APP_KEY`/`REVERB_APP_SECRET` команда `reverb:start` стартует и сразу завершается с кодом 0 (контейнер уходит в рестарт-цикл, в логах только «Starting server»). В `.env` локально прописаны dev-значения (`1` / `larabooru-local-key` / `larabooru-local-secret`), боевые — на Фазе 5.
- **Пустая страница в браузере = устаревший `public/hot`.** Файл остаётся после Docker-Vite и заставляет Laravel отдавать ассеты с `http://0.0.0.0:5173` — если Vite не запущен, страница пустая. Лечение: удалить `larabooru.develop/public/hot` (файл в `.gitignore`), тогда Laravel использует `public/build` (`npm run build`).
- **Локальный запуск без Docker:** `php artisan serve` (порт 8000) + в отдельном терминале `php artisan queue:work --queue=images,video,default --tries=3` (очередь `database` — без воркера загрузки не обрабатываются).
- **`.env` без BOM:** PowerShell 5.1 `Set-Content -Encoding UTF8` добавляет BOM, из-за которого портится первый ключ. Писать файл через `[IO.File]::WriteAllLines($path, $lines, (New-Object System.Text.UTF8Encoding($false)))`.
