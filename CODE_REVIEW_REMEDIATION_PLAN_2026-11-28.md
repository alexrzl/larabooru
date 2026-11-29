# Разбор замечаний ревью от 2026-11-28 и план исправлений

**Дата:** 2026-11-28 (ночь)
**Основание:** [`CODE_REVIEW_2026-11-28.md`](CODE_REVIEW_2026-11-28.md) — 103 замечания (V — 20, F — 18, B — 24, T — 10, S — 5, D — 19), ревью на коммите `7141f31`.
**Что сделано в этом документе:** независимая перепроверка всех замечаний по исходникам (5 параллельных линий: каркас/доступность, фронтенд-код, бэкенд-код, тесты/CI/i18n, Docker/эксплуатация), триаж, приоритезированный план по волнам и батчам, список решений, которые нужны от владельца, и процедура «локально → прод».
**Состояние кода:** на момент разбора `main` = `7141f31`; после волн 0–3 — **`9bb5b97`**, стенд `lb.antipin.net` выложен этим же коммитом (2026-11-29).

**Решения владельца (согласовано 2026-11-28, 23:55):**

| # | Решение |
|---|---|
| **D-1** | **Гибридный адрес поста:** у `public`-постов канонический адрес — числовой `id` (он открыт), у непубличных (`unlisted`, `private`, скрытые/в обработке) — **только ULID**. Числовой id **не должен** резолвить непубличный пост (иначе перебором по `/posts/1..N` видно скрытое). ULID-ветку маршрута оставляем. |
| **D-2** | 2FA в API: сейчас 2FA-пользователю — только `posts.read` (полный `two-factor-challenge` — отдельным решением). Формат ответов API — ADR-отклонение + `docs/api-v1.md`, миграция на JSON:API — отдельным решением. |
| **D-3** | Правка мастер-документов **разрешена**: `TZ_DEVELOPER.md` §6/§7 + ADR-0021 + `docs/design/modals/SPEC.md` (статус). |
| **D-4** | **Dashboard остаётся**, но только для модераторов/админов и как **страница статистики** (не заглушка). Тесты/фикстуры, где `/dashboard` использовался как «просто авторизованная страница», переводятся на `/favorites`/`/posts`. |
| **D-5** | Палитры пересчитываем (ring, solarized, gruvbox, primary-пары) + скрипт контраста в CI; фиксируем в ADR-0022. |
| **D-6** | API v1: документируем отклонение от ADR-0009 (без миграции списков на JSON:API сейчас). |
| **D-7** | Docker dev-DX: минимальный фикс (тома, `XDEBUG_MODE=off`, opcache, `dump-autoload -o`, scheduler, healthcheck vite). |
| **Объём** | Волны 0–5 целиком. **Первая выкладка на прод — после волны 1.** |

---

## 0. Коротко: что предлагается сделать

| Этап | Что | Зачем | Оценка | Статус |
|---|---|---|---|---|
| **Волна 0** | Зелёные гейты: Pint, PHPStan, 5 красных тестов, переводы, формат `.svelte`, CI-шаги | CI не может быть зелёным; 2 из 5 падений — реальные баги | 1 вечер | ✅ **выполнена** — `d000e97` |
| **Волна 1** | Безопасность и целостность данных (комментарии к невидимым постам, 2FA в API, автоскрытие, перегенерация превью, гонки загрузки/голоса, очередь, 404 вместо 403) | То, что может испортить данные или обойти защиту **уже на стенде** | 1 вечер | ✅ **выполнена** — `97d0280` |
| **Волна 2** | Пользовательские баги: мобильная навигация, меню, фильтры, «Запомнить меня», заметки, live-состояние, мёртвый код | То, что видит и обходит владелец на каждом заходе | 2 вечера | ✅ **выполнена** — `572ed40` |
| **Волна 3** | Доступность, модалки по спеке, контраст тем, UI-примитивы, загрузка | WCAG, клавиатура, скринридер, соответствие `docs/design/modals/SPEC.md` | 2 вечера | ✅ **выполнена** — `141a7dd` |
| **Волна 4** | Производительность и архитектура: пагинация комментариев, shared props, N+1, индексы, `PostController` → сервисы, API v1 | Долг, который дешевле закрыть сейчас, чем после 100k постов | 2–3 вечера | — |
| **Волна 5** | Инфраструктура: конфиг Reverb в бандле, CSP, ассеты, gzip, права, Docker-DX, выкладка | Без этого прод-контур и стенд остаются хрупкими | 1 вечер | — |

**Итого ~8–10 вечеров.** Выкладка на прод — контрольными точками, по согласованию (см. §8).

### Фиксация выполнения

| Волна | Батчи | Коммит | Приёмка локально | CI | Выкладка на стенд |
|---|---|---|---|---|---|
| **0. Зелёные гейты** | 0.1–0.8: Pint, PHPStan (`tmpDir` + 13), аналитика B13, контракт `CommentPosted`, 5 красных тестов, `posts.upload`, Prettier для `.svelte`, CI-шаги | `d000e97` | 733 passed / 3728 assertions, 0 failed; pint 615; phpstan 0; переводы 378/378; prettier 0 | run `46226004258` — «Тесты и проверки» ✅ | в составе волн 0–3, ✅ выложено 2026-11-29 (`9bb5b97`) |
| **1. Безопасность и данные** | 1.1 комментарии (B16, IP, спам) · 1.2 2FA в API (B15) · 1.3 перегенерация (B19) · 1.4 жалобы (B20) · 1.5 гонки (B4/B5/B22) · 1.6 очередь/таймауты (B21/B24) · 1.7 утечки/404 (B12/D19) | `97d0280` | 775 passed / 3880 assertions, 0 failed; pint 626; phpstan 0 | run `46226004258` — ✅ (10m39s) | в составе волн 0–3, ✅ выложено 2026-11-29 (`9bb5b97`) |
| **2. Пользовательские баги** | 2.1 навигация (V0/V17) · 2.2 меню/бейдж (V13/V14) · 2.3 ссылки/фильтры (F10/V12.2/F11/F12/V12.7) · 2.4 «Запомнить меня» (F17) · 2.5–2.6 пост (V16/V2/F1/F2/F3/F13/F9) · 2.7 главная/мелочи (V6/V12.1/V12.5/V12.6) · 2.8 Dashboard стаффу + мёртвый код | `572ed40` | 778 passed / 3912 assertions, 0 failed; pint 630; phpstan 0; переводы 413/413; prettier 0; svelte-check 0/0; tsc 0; build OK | run `46227907170` — тесты ✅ (10m35s), docker ❌ Trivy (базовый образ) | ✅ выложено 2026-11-29 в составе волн 0–3 (`9bb5b97`) |
| **3. Доступность и UI** | 3.1 skip-link/h1 · 3.2 даты · 3.3 модалки по SPEC · 3.4 загрузка · 3.5 контраст (D-5,V18) · 3.6 TagInput · 3.7 цвет тега · 3.8 мобильная панель · 3.9 мелочи V10/V12.3/V12.4 · 3.10 адаптивность | `141a7dd` (+`93bec56`, `cfe3cc2` — docs) | 781 passed / 3932 assertions, 0 failed; pint 631; phpstan 0; переводы 420/420; prettier 0; svelte-check 0/0; tsc 0; vp check pass; build OK; contrast 256/256 AA | run `46231989413` — тесты ✅ (10m18s), docker ❌ Trivy (7 CVE в базовом `debian:12`, долг 5.5) | ✅ выложено 2026-11-29 (`9bb5b97`) |
| **4. Производительность и домен** | 4.1 комментарии (B1) · 4.2 shared props (B2/B7, част.) · 4.3 N+1 (B14/B17) · 4.4 индексы (B6) · 4.6 гибридный адрес (D-1) · 4.8 триггеры (F18); **4.5 и 4.7 — не сделаны** | `8419789`, `5b45a7e`, `4cc063c`, `d49dc9a` (+ хотфикс соседей `50474c9`) | 800 passed / 4010 assertions, 0 failed; pint 637; phpstan 0; переводы 421/421; prettier 0; svelte-check 0/0; tsc 0; vp check pass; build OK | ожидает/см. `gh run list` | ✅ выложено 2026-11-29 (`d49dc9a`), миграция индексов применена, smoke 12/12 |

**Прод-выкладка волн 0–3 — ВЫПОЛНЕНА (2026-11-29, 09:36 MSK).** Стенд `lb.antipin.net`: `7141f31` → **`9bb5b97`** (origin/main). Бэкап перед выкладкой: `/var/backups/larabooru/db-20261129T062955Z.dump` (432K) + копия `.env` + `prev-sha` (`7141f31…`). Порядок: maintenance → `git reset --hard origin/main` → `composer install --no-dev -o` → `npm ci` → `rm -rf public/build` + `npm run build` → `migrate --force` (применён partial unique индекс жалоб из 1.4) → `artisan optimize` → `horizon:terminate` → `supervisorctl restart reverb` → `systemctl reload php8.5-fpm` → `up`. Скрипт — `/root/deploy-rev03.sh`, лог — `/root/deploy-rev03.log`. **Smoke:** `/up` и `/health` — 200 (database/redis/disk/queue ok); `/`, `/posts`, `/tags`, `/forum`, `/pools`, `/login`, `/posts/31` — 200; `/comments`, `/notes`, `/favorites` — 302 на вход; explicit-пост `/posts/15` гостем — 404, `/api/v1/posts` — 200, `/api/v1/posts/15` — 404; медиа — 200; `schedule:list` — 4 задачи; тегов с постами — 392; ошибок в `laravel.log` за сутки нет. **Playwright по живому стенду:** skip-link — первый стоп Tab, `main#main` есть; `h1` на главной/посте/теге; мобильная панель — `role="dialog"`, Escape закрывает; модалка — overlay `rgba(9,9,11,.46)` + `blur(1.5px)`, радиус 14px, автофокус в теле, Escape закрывает; Echo state `connected`; ошибок в консоли нет; `--ring` = `oklch(45% 0 0)`. **Откат:** `git reset --hard 7141f31` + пересборка (`composer install --no-dev -o`, `npm ci && npm run build`, `artisan optimize:clear && optimize`) и, если нужно убрать индекс, `migrate:rollback --step=1`; рестарт Horizon/Reverb/FPM. **Не сделано на стенде:** gzip (долг 5.2) и HTTPS (`TODO.md`), поэтому `SESSION_SECURE_COOKIE=false`.

**Повторная выкладка (2026-11-29, 10:45 MSK, волна 4 частично):** стенд `9bb5b97` → **`d49dc9a`** (хотфикс соседей `50474c9`, 4.6 гибридный адрес `8419789`, 4.1 комментарии `5b45a7e`, 4.3+4.4 `4cc063c`, 4.2+4.8 `d49dc9a`). Бэкап не повторялся (данные не менялись с 09:29), миграция `2026_11_29_010000_add_sorting_indexes_to_posts` применена (`migrate:status` — `[10] Ran`), индексы `posts_score_id_index`/`posts_favorites_count_id_index`/`posts_visibility_status_created_at_id_index` в `pg_indexes`. Smoke 12/12 Playwright + `GET /posts/{ulid}/comments` и `/api/v1/posts/{ulid}/comments` (JSON с `meta`). Откат — тот же, целевой sha `9bb5b97`; `migrate:rollback --step=1` уберёт индексы (необязательно, они аддитивны).

**Статус (2026-11-29, 08:40):** **волны 0, 1 и 2 выполнены и зафиксированы** (коммиты `d000e97`, `97d0280`, `572ed40`; пуши в `origin/main`), гейты зелёные: Pint 630 файлов, PHPStan L7 — 0, `app:check-translations` — 413/413, Prettier — 0, `svelte-check` 0/0, `tsc` 0, `vp check` pass, `npm run build` OK, **полный Pest — 0 failed, 778 passed (3912 assertions), 7 skipped** (Windows). CI: **оба прогона волн 0–2 — job «Тесты и проверки» зелёный** (`46226004258` — 10m39s, `46227907170` — 10m35s); job «Сборка образа» красный только на **Trivy: 7 CVE (1 CRITICAL) в базовом `debian:12`** (`libpam*`, `libzstd*`, `linux-libc-dev`) — это долг 5.5 (D15/D17: обновить digest базового образа и убрать dev-пакеты из prod-слоя), к VPS-стенду не относится. Отличия от плана: Prettier — только `.svelte`, без `prettier-plugin-tailwindcss`; CI-порядок `pint → translations → vp check → prettier → phpstan → pest`. По волне 1: `Gate::authorize('create')` добавлен и в API; `statement_timeout` ставится middleware `SearchStatementTimeout` для веб-поиска и `StatementTimeout::run()` в API/тег/артист; 403→404 затронул `PostPagesTest`/`GuestSafePostsTest`; миграция жалоб чистит дубли перед индексом. По волне 2: Dashboard остался страницей статистики для стаффа (решение D-4), мёртвые компоненты удалены (11 файлов + 4 каталога `ui/*`), `Sheet` и header-ветки убраны.

**Волна 3 закрыта коммитом `141a7dd`** (2026-11-29): skip-link и `id="main"`, `h1` на посте и теге, единый `lib/datetime.ts` с `<time datetime>`, `EntityModal` по `SPEC.md` (overlay+blur, 14px, ✕ 44px, автофокус, `fieldset disabled`, фокус на ошибку 422), `PostEditModal` на `ui/tabs`, `UploadZone` (Space/drag/лимиты/Blob) с прогресс-баром, пересчёт палитр до AA + `scripts/check-contrast.mjs` в CI (ADR-0022), `TagInput` на ARIA-APG, цвет тега точкой через `--tag-color`, мобильная панель как диалог, одна форма настроек админки (`PATCH /admin/settings/all`). Гейты — 781 passed (3932 assertions), 0 failed; контраст 256/256. **Дальше — волна 4** (пагинация комментариев, shared props, N+1, индексы, сервисы, гибридный адрес поста, API v1).

**Главный принцип:** сначала «зелёные гейты» (волна 0) — иначе любая следующая правка увеличивает красноту и нечем проверить, что мы ничего не сломали. Затем — данные/безопасность. Затем — то, что видит пользователь. Доступность и перф — после, но до того, как просмотр постов с большим числом комментариев станет проблемой.

---

## 1. Итог перепроверки

| Результат | Кол-во | Комментарий |
|---|---|---|
| Подтверждено кодом (в т.ч. воспроизведением) | **≈70** | Место и формулировка совпадают, фикс подтверждён чтением кода и/или прогоном |
| Подтверждено с уточнением | **≈25** | Суть верна, но масштаб/причина/объём отличаются — поправки в §2 (это меняет порядок работ) |
| **Опровергнуто** | **1** | **B11** — бэкенд-дефекта нет вообще |
| Требуют решения владельца | **7** | D-1…D-7, см. §6 |
| **Найдено сверх ревью** | **15** | См. §3 — часть попадает в те же батчи без роста объёма |

Что проверялось фактически, а не по тексту:

- воспроизведены все **5 падений** тестов и **13 ошибок PHPStan** (с изолированным `tmpDir`);
- `pint --test` — **616 файлов, 12 нарушений, exit 1**; `app:check-translations` — **exit 1** (`posts.upload` в ru и en);
- `vp fmt` действительно игнорирует `.svelte` (208 файлов, форматтер `vite-plus` → oxfmt);
- пересчитаны **7 из 16** строк таблицы контраста (V5) — расхождение ≤ 0.03, таблица ревью достоверна; но добавлен **gruvbox 4.29** (в таблице ревью его не было);
- проверено, что `NavMain`/`NavFooter`/`NavUser`/`AuthCardLayout`/`AuthSplitLayout`/`AppHeaderLayout` **не импортируются нигде**; `twMerge('fixed relative …')` → `relative` (V19) — подтверждено фактически;
- проверено, что **`ASSET_URL` не читается нигде** (D13), `connect-src` merge работает только для `local` (D10), в CI **нет** `app:check-translations`, `vp check` и e2e.

---

## 2. Поправки к ревью (влияют на план)

| ID | Формулировка ревью | Что показал код | Следствие для плана |
|---|---|---|---|
| **B11** | «Опрос `pending`-поста — см. F3 (бэкенд-дефекта нет)» | **Так и есть, дефекта нет**: `clearInterval` есть, `only:['post']` работает | B11 **снят**; остаётся только фронт-часть F3 (backoff) |
| **T7 №5** | «`sidebarTags` отдаёт `safe_post_count` 2 из 3 постов safe, тест ждёт 3» | **Все 3 поста safe** (`PostFactory` → rating `safe`); `safe_post_count` отстаёт на 1, потому что хелпер теста делает `attach()` после `created()`-обсервера. Прод-путь (`UpdatePostTagsAction`) корректен | Не менять продуктовое поведение: **починить хелпер теста** (пересчёт после `attach`) + закрепить прод-путь тестом Action |
| **T7 №2** | «`CommentPosted` расширили, ADR-0021 не обновлён» | Клиент (`posts/Show.svelte:172`) и ответы на комментарии **используют** `parent_ulid`; источник истины — `TZ_DEVELOPER.md:1040` (5 ключей) | Нужно решение D-3: добавить 6-й ключ в ТЗ + ADR + тест (рекомендуется) либо убрать поле (сломает realtime-ответы) |
| **T7 №4** | «Либо тест обновить, либо `sometimes`» | Админ-форма всегда шлёт полный payload; но у страницы **две** независимые формы (V12.4) | Фикс теста сейчас; `sometimes` — вместе с объединением форм в волне 3 |
| **T9** | «`pint --parallel` на Windows даёт ложный `exit 0`» | На этом хосте `--parallel` дал **честный exit 1** и те же 12 файлов. Но `composer lint:check` **зашивает** `--parallel` | Правку 12 файлов делаем; `composer lint:check` переводим на вызов без `--parallel` (иначе совет ревью невыполним) |
| **V1** | «`h1` нет на 9 страницах из 43 (7 auth + posts/Show + tags/Show)» | Auth-страницы **уже** получают `h1` из `AuthSimpleLayout.svelte:38`; `CardTitle` там не используется | `h1` нужен только на `posts/Show` и `tags/Show` → V1 дешевеет до S |
| **V5** | «`Input`/`Textarea`/`Radio` используют `ring-ring/50`» | Без `/50` — `Input`, `Button`; с `/50` — `Textarea`, `Radio`, `Checkbox`, `SelectTrigger`. Плюс **gruvbox** проваливается (4.29), его в таблице не было | В фикс: `--ring` + снять `/50` у 4 компонентов + solarized + gruvbox; ADR-0022 отметить |
| **V10 / S4 / T10** | «Удалить остатки Dashboard» | `TODO.md:49` **планирует «Дашборд админки» на `/dashboard`**, т.е. прямой конфликт с «удалить маршрут» | Решение D-4: удалить маршрут/страницу (рекомендуется) или оставить как заготовку |
| **V12.3** | «Эффект не учитывает `sort`/`rating`» | `rating`/`sort` уходят, но эффект не перезапускается от их смены; двойной путь применения остаётся | Оставляем V12.3 в волне 3 как «один путь применения» |
| **F5** | «Три реализации, клиент и сервер расходятся» | Верно, но **серверные `*_href` не читает никто**: `SidebarTags.apply()` строит URL сам, а `SidebarTagsTest` закрепляет мёртвый вывод | В волне 4: удалить серверный `tagLink` и мёртвые поля, оставить один клиентский путь (или наоборот) — сначала тест |
| **F6 / B10** | «Оставить ULID, числовой id → 301» | **Противоречит решению владельца от 2026-11-28** (`PROGRESS.md:13`: «Адрес поста = Id», коммиты `37b1f27`, `c0c26f2`, `6ed86c1`, `96e72c1`) | Решение D-1: id остаётся каноническим, добить 4–5 мест, где ULID-ссылки остались, + канонический URL в `rel=canonical` |
| **F16** | «`destroy()`/`submit()` не обрабатывают ошибки» | `destroy():55-58` **имеет** `onFinish`; нет обработки только в `submit()` и нет ARIA у табов | Фикс меньше: табы + `submit()`-ошибки + закрытие `confirmDelete` в `onFinish` |
| **B2** | «604 ключа, ≈42.7 КБ» | Замер: **573 ключа, 42.2 КБ**; для гостя `notifications`/`dmails` уже выходят рано | Цифры поправить, суть та же |
| **B8** | «Пять отдельных `Route::prefix('v1')`» | **14 групп** `prefix('v1')` в `routes/api.php` | Свести в одну группу — работа больше, чем «пять» |
| **B16** | «Комментарий через API без проверки видимости» | В вебе **тоже** нет: `CommentPolicy::create` проверяет только право `comments.create`; `Gate::view` нет нигде по цепочке | Фикс ставим в `StoreCommentAction` (закрывает и веб, и API) |
| **B19** | «`media` теряются безвозвратно» | `post_files` не трогаются, `addMedia` пересоздаёт строки; «безвозвратно» — только если job больше никогда не перезапустят | Формулировку смягчить, фикс (статус + порядок удаления) остаётся |
| **D10 / D13 / D18 / D19** | Подано как дефекты прод-контура | Прод-стенд — **VPS без Docker** (`lb.antipin.net`): WS идёт через nginx `/app/` (тот же origin), `forceRootUrl` по домену работает, cron для планировщика есть | Для стенда остаются: **D13** (открытие не тем хостом), **D14** (gzip), **D18** (права/media 404), **D19** (403 вместо 404), **D9-аналог** после смены домена. D10/D1/D2/D4–D8/D15–D17 — только локальные Docker-контуры |
| **D11** | «`.env.production` отключает Secure» | Для локального http-контура это **нужно**; `docs/deploy.md:92` требует `true`, `:122` советует `false` — противоречие в самом документе | После HTTPS на стенде (TODO) — `true`; сейчас в плане: убрать явный `false` только из **шаблона**-контура и описать правило |

---

## 3. Найдено сверх ревью (проверено, дешёвое)

| # | Что | Где | Батч |
|---|---|---|---|
| 1 | Блок «Лайки» печатает `post.score`, а `VoteWidget` живёт на `liveScore` → после голосования **два разных числа** | `posts/Show.svelte:397` | 2.5 |
| 2 | У веб-комментариев `ip_addr = NULL` (веб передаёт `null`, API передаёт IP) → модерация без IP | `Http/Controllers/CommentController.php:48-54` | 1.1 |
| 3 | На странице поста отдаются **все** комментарии, включая `is_spam=true` (в API спам фильтруется) | `PostController.php:116` | 1.1 |
| 4 | Добавление поста в пул **без** `Gate::authorize('view', $post)` → по ULID можно добавить чужой private-пост | `PoolPostController.php:21-35` | 1.7 |
| 5 | `statement_timeout` ставится из `PostSearchService::baseQuery()`, который вызывается и из `relatedPosts()` обычной страницы → 5-секундный лимит на рендер | `PostSearchService.php:91` | 1.6 |
| 6 | API `posts?sort=score` — курсор по неуникальной колонке без tie-breaker (ADR-0009 требует детерминизма) | `Api/V1/PostController.php:55` | 4.7 |
| 7 | `layouts/settings/Layout.svelte:32` рендерит `<h2>` **до** `<h1 class="sr-only">` страницы | `layouts/settings/Layout.svelte:32` | 3.1 |
| 8 | Ссылки тегов — сырые `<a>` по всему сайту (не только в `TagPill`) | `posts/Show.svelte:405`, `tags/Show.svelte:91`, `posts/Index.svelte:329` | 2.3 |
| 9 | Поле поиска на главной без доступного имени (только `placeholder`) | `Home.svelte:38-44` | 3.9 |
| 10 | Мёртвые ui-примитивы помимо V9: `ui/collapsible`, `ui/skeleton`, `ui/navigation-menu` | `resources/js/components/ui/*` | 2.8 |
| 11 | Выезд мобильной панели `transition:fly` 300 мс без `motion-reduce` | `ui/sidebar/Sidebar.svelte:57` | 3.8 |
| 12 | Тесты `DashboardTest`, `SharedPropsTest:30` тоже используют `/dashboard` (ревью их пропустило) | `tests/Feature/*` | 2.8 |
| 13 | `types/comment.ts:13` и `docs/props-contract.md:283` утверждают «числовой `post_id` маршрут не принимает» — после `37b1f27` неверно; `props-contract.md:79` не содержит `id` поста | `resources/js/types/comment.ts`, `docs/props-contract.md` | 4.6 |
| 14 | `QuickFilterCookieTest` зелёный **ложно**: тестовый HTTP-клиент сам шифрует cookie, поэтому баг V12.7 не ловится | `tests/Feature/*/QuickFilterCookieTest.php` | 2.3 |
| 15 | `PostGrid` JSDoc: «по умолчанию — на страницу поста по ULID», код строит `/posts/{id}` | `PostGrid.svelte:15-16` | 4.6 |

---

## 4. Триаж

### 4.1. «Важное» — до следующей выкладки на прод (волны 0–1)

| ID | Суть | Почему срочно |
|---|---|---|
| T1, T7, T9, T2, T4, T3 | Красные гейты: PHPStan, Pest, Pint, `.svelte`, переводы, CI | Пайплайн не может быть зелёным → нет регрессионного щита |
| B13 | Аналитика просмотров не пишет subject | Метрика ТЗ 8.2 мертва, тест красный |
| B16 (+ веб) | Комментарий к невидимому посту по ULID | Обход модерации + broadcast/уведомление автору |
| B15 | API-токен при включённом 2FA | Украденный пароль даёт `dmail` + `posts.write` в обход 2FA |
| B19 | Перегенерация превью публикует скрытый/удалённый пост | Обход модерации без действия модератора |
| B20 | Один аккаунт тремя жалобами скрывает пост | Автоскрытие чужих постов |
| B4, B5, B22 | TOCTOU по `md5`, потеря голоса, мусорные DMail-треды | Портят данные при обычном двойном клике |
| B21, B24 | `retry_after` 90 < таймаута 1800; `statement_timeout` не снимается | Дубли транскода, лимит уезжает в чужие запросы |
| B12, D19a | Гостю отдаётся объём скрытого; private-пост отдаёт 403 вместо 404 | Нарушение ADR-0020, лишняя информация |
| V0, V13, V12.7 | На телефоне нет навигации; меню не закрывается; «запомнить фильтр» не работает | Владелец упирается в это на каждом мобильном заходе |

### 4.2. «Среднее» — волны 2–3 (ближайшие 2–4 вечера)

Мобильная навигация/каркас (V0, V15, V17), дропдауны и бейдж (V13, V14), ссылки и фильтры (F10, F11, F12, V12.2, V12.7), «Запомнить меня» (F17), заметки (V16), live-состояние (F1, F2, F3, F13, F9), главная (V6, V12.1, V12.5, V12.6), мёртвый код и Dashboard (V9, V19, S4, T10), доступность (V1–V3, V7, V8, V10, V18), модалки и загрузка (V4, F14, F15, F16), контраст (V5).

### 4.3. «Несрочное» — волны 4–5 и «вне объёма»

Производительность и архитектура (B1, B2, B3, B6, B7, B14, B17, B18, B8, F5), гигиена типов (F4, F7, F8, F18, S2, S3), инфраструктура (D1–D9, D12–D18), адаптивность «по рукам» (V11).

---

## 5. План по волнам и батчам

Формат: **батч → замечания → что делаем → приёмка**. Оценка: **S** ≤ 15 мин, **M** ≤ 2 ч, **L** > полдня. Один батч = один коммит (или 1–2 маленьких), после каждого — гейты из §7.1.

### Волна 0. Зелёные гейты (1 вечер) — ✅ выполнена (`d000e97`)

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **0.1. Pint** | T9, B9 | `vendor/bin/pint` (12 файлов), включая `routes/web.php` (два statement'а в строке, отступ `:253`); в `composer.json` `lint:check` → `pint --test` **без** `--parallel` | `pint --test` → 0 | S |
| **0.2. PHPStan** | T1, PS1–PS13, S5 | `tmpDir: build/phpstan` в `phpstan.neon`; `PostController:332` — валидация cookie вместо каста; аннотации `array{...}`/`list<string>` у `sidebarTags`/`tagLink`/`excludedTagNames`; `MediaUrl:100` убрать мёртвую ветку `=== null`; `CommentResource:49`/`DmailResource:32` — `@phpstan-ignore` с комментарием (larastan-ФП, касты есть); CI — кэш `build/phpstan`; заодно устаревший комментарий в `PostController:49-51` | `phpstan analyse` → `[OK] No errors` (чистый кэш) | M |
| **0.3. Аналитика** | B13, T7№1 | В `TrackPageView` резолвить пост явно (`Post::find` / `where('ulid')` — как `PostController::show`), передавать модель в `track()` | `AnalyticsTest` зелёный, `posts.viewed.subject_id` пишется | S |
| **0.4. Контракт `CommentPosted`** | T7№2 | **Решение D-3.** Рекомендуется: добавить `parent_ulid` (nullable) в `TZ_DEVELOPER.md` §6/§7, ADR-0021 и `BroadcastEventsTest`; клиент уже готов | тест контракта зелёный, ТЗ/ADR согласованы | S |
| **0.5. Устаревшие тесты** | T7№3–5 | Удалить `tests/Unit/ExampleTest.php`; `tests/Feature/ExampleTest.php` переписать на `posts/Index` (на `/` давно лента); `HomeModesTest` — полный payload; `PostTagStatsTest` — пересчёт счётчиков после `attach()` + тест прод-пути `UpdatePostTagsAction` | 5 падений → 0 | M |
| **0.6. Переводы и CI** | T4, S1, S5 | `posts.upload` в `lang/{ru,en}/posts.php`; в CI — шаг `app:check-translations` и `vp check` (сейчас его в CI **нет**); статус в `docs/design/modals/SPEC.md:17` (мастер-док → по разрешению, D-6) | `app:check-translations` → 0 | S |
| **0.7. Формат `.svelte`** | T2 | Сделано: `prettier@3.10.1` + `prettier-plugin-svelte@4.2.0`, `.prettierrc` под текущий стиль (`printWidth 80`, `tabWidth 4`, `singleQuote`, `htmlWhitespaceSensitivity: css` — как `vite.config.ts → fmt`), `.prettierignore` (ui-примитивы, Wayfinder, vendor), скрипты `format`/`format:fix`, прогон по 84 файлам отдельным коммитом, шаг `npm run format` в CI | `prettier --check` → 0, `svelte-check` 0/0, `npm run build` OK | M |
| **0.8. CI-порядок** | T3 | Порядок шагов: pint → phpstan → translations → `vp check` → prettier → pest; e2e-джоб — после волны 2 (см. 2.8) | CI-файл валиден, локальный прогон повторяет | S |

**Приёмка волны 0:** `pint --test` 0, `phpstan` 0, `app:check-translations` 0, `prettier --check` 0, `svelte-check` 0/0, `tsc` 0, `npm run build` OK, **полный `php artisan test` зелёный** (728+ passed). Только после этого двигаемся дальше.

### Волна 1. Безопасность и целостность данных (1 вечер) — ✅ выполнена (`97d0280`), контрольная точка выкладки №1

**Статус:** батчи **1.1–1.7 закрыты**, локальные гейты зелёные (775 passed / 3880 assertions), CI «Тесты и проверки» — зелёный. Выкладка на стенд **ещё не выполнена** (ждёт команд владельца, бэкап БД обязателен из-за миграции жалоб).

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **1.1. Видимость комментариев** | B16 + §3.2, §3.3 | `Gate::authorize('view', $post)` в `StoreCommentAction` сразу после `findOrFail` (закрывает веб **и** API); фильтр `is_spam` для не-стаффа в веб-списке; `ip_addr` в веб-`CommentController` | тесты: веб/API 403 на private/pending, спам не виден гостю, IP пишется | M |
| **1.2. 2FA в API** | B15 | **Решение D-2.** Рекомендуется сейчас: 2FA-пользователю — только `posts.read` (`abilitiesFor`) + честный докблок + тест. Полный `two-factor-challenge` — отдельно, если нужен мобильный клиент | тест: 2FA-юзер не получает `dmail`/`posts.write` | S/M |
| **1.3. Перегенерация превью** | B19 | Сохранять статус до `handle()` и восстанавливать после (или флаг «не публиковать»); удаление `media` — после успешной обработки | тест: `flagged`/`deleted` остаются скрытыми после `media:regenerate-previews` | S |
| **1.4. Жалобы** | B20 | Миграция: partial unique `(post_id, user_id) where is_resolved = false` (+ чистка дублей перед индексом); `AutoFlagPostJob` считает `distinct user_id` и исключает автора | тест: 3 жалобы одного юзера не скрывают пост; 3 разных — скрывают | S/M |
| **1.5. Гонки: загрузка/голос/DMail** | B4, B5, B22 | `withTrashed()` в проверке md5 + `catch (UniqueConstraintViolationException)` → то же `ValidationException`; `DB::transaction` вокруг delete+create в `VotePostAction`; в `DmailController` — сначала валидация получателя, затем транзакция «тред + письмо»; API-список — тот же критерий, что в вебе | тесты на дубликат/двойной голос/неудачного получателя | S |
| **1.6. Очередь и таймауты** | B21, B24 + §3.5 | `DB_QUEUE_RETRY_AFTER=1860` в `.env.example` + конфиг-тест «retry_after > timeout» для всех соединений; `StatementTimeout` — `try/finally` с `RESET`, вызов только для поискового пути (не из `relatedPosts`) | конфиг-тест зелёный; тест «после поиска лимит снят» | S |
| **1.7. Утечки и статусы** | B12, D19a + §3.4 | `counters.hidden` — только стаффу; private-пост → **404** (ADR-0020), не 403; `Gate::authorize('view', $post)` при добавлении в пул | тесты: гость не видит `hidden`, private → 404, пул-403 | S |

**Приёмка волны 1:** targeted-тесты + полный прогон; отдельный коммит на батч. **Выкладка на стенд** по §8 (контрольная точка №1) — безопасность иначе живёт только локально.

### Волна 2. То, что видит пользователь (2 вечера) — ✅ выполнена (`572ed40`), контрольная точка выкладки №2

**Статус:** батчи **2.1–2.8 закрыты**, локальные гейты зелёные (778 passed / 3912 assertions; pint 630; phpstan 0; переводы 413/413; prettier 0; svelte-check 0/0; tsc 0; build OK), CI «Тесты и проверки» — зелёный (`46227907170`). Выкладка на стенд **ещё не выполнена**.

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **2.1. Мобильная навигация** | V0, V17 | `lib/navigation.ts` с `contentNav`/`moderationNav` (единый источник для шапки и сайдбара); в `AppSidebar` — `lg:hidden`-группа на `NavMain.svelte` (он уже есть и не используется); `aria-current="page"`; скрыть поиск/теги в icon-режиме; английские подписи → `lang/*` | на 375px бургер → Home/Posts/Tags/Forum/Pools + «Модерация» по тем же правам | M |
| **2.2. Дропдауны и бейдж** | V13, V14 | `props.onClick` → `props.onclick` в 6 местах; `onclick` в пункты «Модерации»; `asChild` у `DropdownMenuTrigger` в колокольчике; фокус на первый пункт + Escape на `window`; общий `<UnreadBadge count>` (99+, `aria-label`) и чтение `$dmailCount` в шапке/меню | меню закрывается после перехода; Escape работает; бейдж растёт по WS | M |
| **2.3. Ссылки, фильтры, cookie** | F10, V12.2, F11, F12, V12.7 + §3.8, §3.14 | `<a>` → `<Link>`: `PostCard`, `PaginationLinks`, `TagPill`, быстрые фильтры, ссылки тегов; «Применить» передаёт `period` (или hidden-поле + серверное условие); `posts:return` читает `page.url`; `posts_quick` в `except` `EncryptCookies` + тест с `disableCookieEncryption()` | «Лучшее за неделю» → «Применить» сохраняет период; cookie запоминается | M |
| **2.4. «Запомнить меня»** | F17 | hidden-input только при `checked` (`value ?? '1'`), объединить `onclick` с пользовательским, `rounded-[4px]`; тест «remember=true уходит» | вход переживает закрытие браузера | S |
| **2.5. Заметки и заголовок поста** | V16, V2 (частично) + §3.1 | Обёртка `w-fit` вокруг медиа и оверлея (или расчёт `object-fit`-бокса); в `NoteEditor` — `preview`/постер вместо `sample`-видео; `AppHead` — «Пост #ID — теги», не ULID; `alt` из тегов; блок «Лайки» — из `liveScore` | заметки совпадают с картинкой; на видео редактор работает; вкладка осмысленная | M |
| **2.6. Live-состояние** | F1, F2, F3, F13, F9 | `$effect`-синк props→`liveComments` по `ulid`; откат избранного + `pending` (паттерн `VoteWidget`); `onFinish`/`onHttpException` в `VoteWidget` + `aria-live`; опрос `pending` — лимит попыток/backoff/`document.hidden`; счётчик подписок на канал в `useEcho` | комментарий виден после отправки без F5; кнопки не залипают; выход с `/dmails` не убивает колокольчик | M |
| **2.7. Главная и мелочи** | V6, V12.1, V12.5, V12.6 | Ссылки «Пользователи»/«Скрытые» — по правам и на `/admin/flagged`; `forum.unlock` в оба языка; `$t` в триггерах `Select`; `scope="col"`, подписи колонок, `sr-only`, `Input` в таблице тегов | нет 403 по клику; модератор видит «Разблокировать» | S |
| **2.8. Dashboard для стаффа + мёртвый код** | V9, V19, S4, T10 + §3.10, §3.12 | **Решение D-4: страницу не удаляем.** (1) Гейт `moderator|admin` на маршрут `/dashboard`; (2) `Dashboard.svelte` — реальная сводка (посты за сутки/неделю, очередь модерации, жалобы, новые пользователи, очередь Horizon) из готовых сервисов (`CountersService`, аналитика); (3) `Home.svelte` — заголовок `common.home`, не `dashboard`; (4) 6 фикстур с `/dashboard` (BannedUser/AdminPages/ExternalAnalytics/EmailVerificationConfig/LazyLoading/Avatar) → `/favorites`/`/posts`; (5) `DashboardTest`/`SharedPropsTest` — под стафф-роль; (6) e2e-хелперы `login()`/`register()` → `/`; (7) удалить мёртвые 10 файлов + `Sheet` + ветки `variant === 'header'` + Dashboard из `AppHeader`; (8) e2e smoke-джоб в CI | `/dashboard` → 403 обычному, 200 модератору с цифрами; `grep -r dashboard` в `routes`/`Home` → 0 | M |

**Приёмка волны 2:** полный прогон + svelte-check/tsc/build + ручной smoke в браузере (мобильный вьюпорт 375, меню, фильтры, загрузка). Выкладка — контрольная точка №2.

### Волна 3. Доступность, модалки, UI (2 вечера) — ✅ выполнена (`141a7dd`)

**Статус:** батчи **3.1–3.10 закрыты**. Локальные гейты: Pest **781 passed (3932 assertions), 7 skipped, 0 failed**; Pint 631 файл; PHPStan L7 — 0; `app:check-translations` — 420/420; Prettier — 0; `svelte-check` 0/0; `tsc` 0; `vp check` pass; `npm run build` OK; `node scripts/check-contrast.mjs` — **256/256 пар AA** (текст 4.5:1, ring 3:1). Отличия от плана: (1) V12.3 — оставлен **один путь** применения фильтров (кнопка «Применить»), debounce-эффект удалён; (2) V12.4 — секции настроек сведены в одну форму с **новым** `PATCH /admin/settings/all` (`UpdateAllSettingsRequest`, +3 теста), старые `settings`/`settings/platform` оставлены для совместимости; (3) V8 — цвет группы больше не красит текст бейджа, а рисует точку через `--tag-color` (hex уже валидируется в `TagCategoryColorController`); (4) V11 закрыт только по разметке (`break-words` форума, `min-w-0` колонок) — полный ручной прогон по брейкпоинтам вынесен в `TODO.md`; (5) палитры пересчитаны скриптом, минимальные сдвиги L зафиксированы в ADR-0022.

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **3.1. Каркас и заголовки** | V1 + §3.7 | skip-link первым элементом (`sr-only focus:not-sr-only`), `id="main"` на `<main>`; `h1` на `posts/Show` и `tags/Show`; порядок `h1`/`h2` в `settings/Layout` | Tab → skip-link; у страниц есть `h1` | S |
| **3.2. Даты** | V3, S3 | `lib/datetime.ts`: `formatDateTime(value, locale)` + `<time datetime>`; убрать `toLocaleString()` без локали из `CommentList`/`forum/Show` | одна дата в одном формате на странице | S |
| **3.3. Модалки по спеке** | V4, F16 | Overlay `rgba(9,9,11,.46)` + blur, радиус 14px, паддинги 18/20, ✕ 44px, autofocus первого поля, `<fieldset disabled>`, фокус на первое поле с ошибкой; табы `PostEditModal` на `ui/tabs`; ошибки `submit()`/`confirmDelete` | сверка с `SPEC.md` §2/§3/§5 | M |
| **3.4. Загрузка** | F14, F15 | Space `preventDefault`; счётчик глубины drag; лимиты в props и проверка в `choose()`; `$effect`-cleanup с `revokeObjectURL`; превью вне `role=button`; прогресс-бар `role="progressbar"` + `aria-valuenow` | Space не скроллит; 800 МБ отбивается до отправки | M |
| **3.5. Контраст и токены** | V5, V18 | **Решение D-5.** `--ring` ≈ `oklch(0.45 0 0)`, снять `/50` у `Textarea`/`Radio`/`Checkbox`/`SelectTrigger`; затемнить `solarized` `muted-foreground`/`primary`, подтянуть `gruvbox`/`rose-pine`/`catppuccin`/`tokyo-night`/`dracula` до 4.5:1; `text-white` → `text-destructive-foreground` в `Button`/`Badge`; скрипт `scripts/check-contrast.mjs` в CI; отметка в ADR-0022 | скрипт: 0 пар < 4.5 (текст) / 3 (UI) | M |
| **3.6. Автокомплит тегов** | V7 | `role="option"` без вложенного `button` (`tabindex=-1`), `aria-activedescendant`, `click` вместо `mousedown+setTimeout`, при лимите — не `disabled` | стрелки озвучиваются; теги удаляются при лимите | M |
| **3.7. Цвет тега** | V8 | Валидация hex + контраст к фону при сохранении; цвет — через `--tag-color` (полоска/точка), не сырой `color` | светлый hex не делает текст нечитаемым | S |
| **3.8. Мобильная панель** | V15 + §3.11 | `role="dialog" aria-modal`, Escape, focus-trap, `overflow:hidden` на body, `$t` для «Close»; `motion-reduce` для `fly` | панель ведёт себя как модалка | M |
| **3.9. Мелочи V10** | V10, V12.3, V12.4 + §3.9 | 99+/`aria-label`, `ChevronDown`, «Repository/Documentation» → `lang/*` + реальные ссылки, `Heart` иконка, ключи `each` по id, `Spinner` `role="status"`+`motion-reduce`, `aria-label` у поиска на главной; один путь применения фильтров; одна форма настроек + `Checkbox` | — | M |
| **3.10. Адаптивность** | V11 | `break-words` телу форума, `min-w-0` колонкам настроек; остальное — ручной прогон по брейкпоинтам (сверить с `TODO.md:15`) | нет горизонтального скролла на 375px | S/M |

### Волна 4. Производительность, домен, архитектура (2–3 вечера) — ⏳ **частично выполнена** (`8419789`, `5b45a7e`, `4cc063c`, `d49dc9a`)

**Статус (2026-11-29, вечер):** закрыты **4.1, 4.2 (част.), 4.3, 4.4, 4.6, 4.8 (част.)**; **4.5** и **4.7** остались на следующую сессию; **F4/F8** отложены осознанно (латентны, широкий радиус). Полный Pest — **800 passed (4010 assertions), 0 failed, 7 skipped**; Pint 637; PHPStan 0; переводы 421/421; Prettier 0; svelte-check 0/0; tsc 0; `vp check` pass; build OK. **Выложено на стенд** (`d49dc9a`): миграция индексов применена, smoke 12/12, `GET /posts/{ulid}/comments` и API-список отдают `meta`. Отличия от плана: 4.2 — `sidebarTagsGlobal` оставлен немедленным (на него опираются тесты), `notifications`/`dmails` — `defer('header')`, права/роли не кэшировались отдельно (spatie уже кэширует); 4.8 — F18 сделан, F7 несовместим с Inertia `Link` в `asChild` (оставлен permissive-тип), F4/F8 — в бэклог.

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **4.1. Комментарии** | B1 | Веб — первые 50 + «показать ещё» (курсор) и `commentsMeta` в props; API — `cursorPaginate` + `meta`/`links`; в `CommentList` — `$derived`-`Map` от `parent_ulid` вместо двойного `repliesOf()`; обновить `docs/props-contract.md` + `assertInertia` | пост с 1000+ комментариев открывается за секунды | M |
| **4.2. Shared props** | B2, B7 | `Cache::rememberForever` для `translations` (сброс по mtime/деплою) и `tagColors`; `notifications`/`dmails`/`sidebarTagsGlobal` — `optional`/`defer`; кэш прав/ролей; `avatar` — в eager-load | payload главной страницы −40 КБ; запросов на гостя меньше | M |
| **4.3. N+1** | B14, B17 | `->with('files')` во всех выборках с `PostResource` + `loadMissing` в `MediaUrl`; `favorites` — `withExists`/ограниченный eager-load; тест числа запросов на ленту и на страницу поста | запросов на ленту −80 | S |
| **4.4. Индексы** | B6 | Миграция: `(score DESC, id DESC)`, `(favorites_count DESC, id DESC)`, `(visibility, status, created_at DESC)`; `EXPLAIN (ANALYZE, BUFFERS)` на 100k | `IndexesAndPlansTest` + планы без full scan | M |
| **4.5. Сервисы** | B3, F5 + §3.5 (SidebarTagsTest) | `App\Services\Tags\SidebarTagsBuilder` (и `PostNeighborsService`); убрать дубль `tagLink` из `HandleInertiaRequests`; решить судьбу мёртвых `*_href` (сервер их не должен считать, если клиент их не читает) — **сначала тест**, потом удаление | `PostController` ≤ ~400 строк; тесты сайдбара зелёные | L |
| **4.6. Гибридный адрес поста** | B10, F6 + §3.13, §3.15 | **Решение D-1.** `posts/{post}`: если параметр числовой — резолвить **только** `public` + `active` (иначе 404, без раскрытия существования); ULID — резолвит всегда, доступ по политике. Ссылки строить по правилу: `public` → `/posts/{id}`, остальные → `/posts/{ulid}` (единый хелпер на PHP и TS — `PostUrl`/`postUrl()`); поправить `comments/Index`, `notes/Index`, `FlaggedPostResource`/`TopPost` (добавить `id` + `ulid` в props-контракт + `assertInertia`); `rel=canonical` — только для public; редиректы после upload/edit — по тому же правилу; поправить `types/comment.ts`, `props-contract.md:79,283`, JSDoc `PostGrid` | гость не перебирает скрытое по id; ссылки не 404; документы не врут | M |
| **4.7. API v1** | B18, B8 + §3.6 | **Решение D-6.** Либо `JsonApiCollection` + `cursorPaginate` во всех списках + tie-breaker в `posts?sort=score`, либо отдельный ADR «отклонение от ADR-0009» + `docs/api-v1.md` | форматы совпадают с ADR (или отклонение зафиксировано) | M/L |
| **4.8. Гигиена фронта** | F4, F7, F8, F18 | `t` — `$derived` от `page.props.translations` (`.svelte.ts`); `HTMLButtonAttributes` вместо `[key: string]: any`; сторы → runes в `SidebarProvider`; `class`/`...rest` у триггеров | `tsc`/`svelte-check` 0; опечатки в `variant` ловятся | M |

### Волна 5. Инфраструктура и выкладка (1 вечер)

| Батч | Замечания | Что делаем | Приёмка | Оценка |
|---|---|---|---|---|
| **5.1. Прод-критичное** | D9, D10, V20 | Reverb-конфиг — **runtime**: `window.__REVERB__` в `app.blade.php` + чтение в `lib/echo.ts` (2 файла) вместо запекания `VITE_*` в бандл; `connect-src` для Reverb из env; `font-src` для Vite в `csp.local` | бандл не содержит `localhost`/`local-key`; WS работает без пересборки | M |
| **5.2. Стенд и ассеты** | D13, D14, D18, D11, D12 | `asset_url` из env (или `URL::useAssetOrigin('/')`) — открытие по другому хосту не ломает CSS/JS; gzip в nginx; права `www-data` 775/664 и `umask 022` в деплое; правило `SESSION_SECURE_COOKIE` (шаблон/док без противоречия); генерация Reverb-ключей в `deploy.md` | `curl -H 'Accept-Encoding: gzip'` → `Content-Encoding`; media 200 после деплоя | S |
| **5.3. Docker-DX** | D1, D2, D4, D5, D6, D7, D8, D16, D17 | **Решение D-7.** Минимум: `XDEBUG_MODE=off` по умолчанию, `opcache.validate_timestamps=0`, `composer dump-autoload -o`, named volumes для `vendor`/`node_modules` (+`bootstrap/cache`, `storage/framework`), сервис `scheduler` в оба compose, healthcheck `vite`, `procps`, `appendonly no` в dev, `stop_grace_period`/`appendfsync` в prod, `service_healthy` у horizon/reverb, пиннинг версий | `/login` < 1 с, полный Pest в контейнере < 10 мин, `schedule:list` не пуст, счётчики тегов ≠ 0 | M |
| **5.4. Версия и runbook** | D3 | `APP_VERSION`/git sha в `/health` и подвал админки; runbook «Redis Restarting → AOF», «стейл-образ», откат по digest | стейл-код виден сразу | S |
| **5.5. Trivy и базовый образ** | D15, D17 | **Долг, найденный на CI:** Trivy падает на 7 CVE (1 CRITICAL) в базовом `debian:12` — `libpam*`, `libzstd*`, `linux-libc-dev`. Обновить digest `php:8.4-fpm-bookworm`, вынести установку security-обновлений в отдельный слой (кэш GHA переиспользует старый `apt-get upgrade`), убрать `-dev`-пакеты из `prod`-слоя (multi-stage purge), обновить `nginx:1.27-alpine`/`mailpit` (D15) | `docker build --target prod` → Trivy 0 HIGH/CRITICAL | M |

---

## 6. Решения, которые нужны от владельца

| # | Вопрос | Варианты | Рекомендация |
|---|---|---|---|
| **D-1** | Канонический адрес поста: ревью советует ULID + 301 с id, но 2026-11-28 решено «Адрес поста = Id» | (а) id канонический, добить ULID-ссылки и документы; (б) развернуть на ULID + 301 | **✔ согласовано: гибрид** — public по `id`, непубличные только по ULID, числовой id не резолвит скрытое (см. шапку) |
| **D-2** | 2FA в API-токенах | (а) сейчас урезать abilities 2FA-пользователю до `posts.read`; (б) сделать полный `POST /api/v1/auth/two-factor-challenge`; (в) (а) сейчас + (б) в бэклог | **✔ согласовано: (а)** |
| **D-3** | `parent_ulid` в событии `CommentPosted` против ТЗ (5 ключей) | (а) добавить 6-й ключ в `TZ_DEVELOPER.md` §6/§7 + ADR-0021 + тест; (б) убрать поле из события (сломает realtime-ответы на комментарии) | **✔ согласовано: (а)**, правка мастер-документов разрешена |
| **D-4** | Остатки Dashboard: ревью и `PROGRESS.md` — «отказались», `TODO.md:49` — «собрать дашборд админки на `/dashboard`» | (а) удалить маршрут/страницу, сводку позже сделать на `/admin/analytics`; (б) оставить `/dashboard` как заготовку и не трогать тесты | **✔ согласовано: оставить, но только для модераторов/админов и наполнить статистикой** (батч 2.8) |
| **D-5** | Контраст тем: 7 именованных схем имеют пары ниже AA, `solarized` — 2.2:1 | (а) пересчитать `--ring` + solarized/gruvbox/primary-пары, скрипт в CI (визуально темы изменятся); (б) только `--ring` и `text-white`→токен, палитры не трогать; (в) отложить | **✔ согласовано: (а)** |
| **D-6** | API v1 против ADR-0009 (5 списков — offset + плоский JSON) | (а) привести к `JsonApiCollection`+курсор (ломает клиентов, L); (б) ADR-отклонение + `docs/api-v1.md`, миграция позже; (в) сделать сейчас всё | **✔ согласовано: (б)** |
| **D-7** | Docker dev-стенд (5–17 с/страница): чинить или жить с этим | (а) минимальный DX-фикс (тома, xdebug off, opcache, autoload -o); (б) перенос проекта в WSL2; (в) не трогать | **✔ согласовано: (а)** |

---

## 7. Как работаем: локально → прод

### 7.1. Гейты после каждого батча (локально, Windows)

```powershell
cd "D:\Work folder\Orphen\AI Projects\larabooru\larabooru.develop"

php vendor/bin/pint --test                     # без --parallel (composer lint:check его зашивает)
php vendor/bin/phpstan analyse --no-progress   # после tmpDir — без internal error
php artisan app:check-translations
php artisan test --filter="Analytics|Broadcast|HomeModes|PostTagStats|Example"   # точечно
npm run types:check                            # svelte-check
npm run tsc
node node_modules/vite-plus/bin/vp check       # vp.ps1 блокируется ExecutionPolicy
npm run build                                  # после правок .svelte/маршрутов (Wayfinder)
npx prettier --check "resources/js/**/*.svelte"  # после 0.7
```

**Полный `php artisan test`** — один раз на батч/волну и перед выкладкой (~9 мин на хосте). Хост-Windows: 7 тестов скипаются (медиа/temp), в Linux-контейнере их 0 — **перед выкладкой эталон — прогон в контейнере** (`docker compose exec -T app php artisan test`), если Docker-стенд поднят.

Квирки, которые уже стоили времени: `vp.ps1` — только через `node`; `composer lint:check` содержит `--parallel`; `php artisan test --filter` не показывает причину скипов; локальная `larabooru_develop` в `.env` отсутствует — тесты живут на `larabooru_develop_test` из `phpunit.xml`.

### 7.2. Дисциплина коммитов

- один батч = один коммит (форматирование — отдельным, «без логики»);
- сообщение: `fix(posts): …`, `test(posts): …`, `chore(ci): …`, `perf(posts): …`, `a11y(modals): …` — как в истории проекта;
- в конце блока — обновить `docs/PROGRESS.md` (правило `AGENTS.md`): что сделано, что осталось, какие гейты зелёные;
- props меняются только вместе с `docs/props-contract.md` + `assertInertia`-тестом (правило проекта);
- перед выкладкой — напоминание владельцу сделать push (репозиторий на `main`).

### 7.3. Выкладка на прод (VPS `lb.antipin.net`, без Docker)

Прод — стенд на Ubuntu (PHP-FPM 8.5, nginx 1.28, PG 16, Redis 8, Horizon + Reverb под supervisor, cron `schedule:run`). Деплой — по `docs/dev-phase-12.md:40-53`:

```bash
cd /var/www/larabooru            # путь стенда
git reset --hard origin/main      # после push владельцем
composer install --no-dev --optimize-autoloader
npm ci && npm run build           # set -o pipefail! (иначе падение сборки маскируется)
php artisan migrate --force
php artisan optimize              # config/route/view/events cache
php artisan horizon:terminate     # подхватить новый код воркерами
systemctl reload php8.5-fpm       # opcache.validate_timestamps=0
```

Порядок безопасной выкладки: **сначала миграции, потом сброс кэшей, потом рестарт воркеров**, затем smoke.

**Smoke после выкладки (5 минут):**

1. `/up`, `/health` → 200/ok; `artisan --version` и git sha совпадают с HEAD.
2. `/`, `/posts`, `/posts/{id}`, `/tags`, `/forum`, `/pools` → 200 и рендерятся (не «голый HTML» — проверить, что CSS подхватился).
3. Вход демо-пользователем, загрузка тестового PNG → пост появляется **без F5** (это регресс из PROGRESS), превью и sample отдаются 200.
4. Комментарий к посту → появился без F5; второй пользователь видит.
5. Гость: explicit-пост → 404 (после волны 1), лента — только safe.
6. Private-пост гостем → **404** (после 1.7), не 403.
7. Real-time: два браузера, голос/комментарий → счётчик меняется; WS через `/app/` (CSP не ругается).
8. `php artisan schedule:list`; `select count(*) from tags where post_count > 0` → не 0 (планировщик работает).
9. `grep -R 'localhost\|larabooru-local-key' public/build` → пусто.
10. Логи: `storage/logs/laravel.log`, `supervisorctl status`.

**Откат:** предыдущий код — `git reset --hard <предыдущий sha>`, `php artisan migrate:rollback --step=1` при несовместимой миграции (в волнах 1 и 4 миграции есть — проверить обратимость), `php artisan optimize:clear`, рестарт FPM/Horizon. Медиа-файлы миграции не трогают, но перед 1.4 (индекс жалоб) и 4.4 (индексы) — снять `pg_dump`.

### 7.4. Контрольные точки выкладки

| Точка | Когда | Что проверяем на стенде |
|---|---|---|
| **№1** | После волны 1 | безопасность (комментарий к private → 403, private → 404, статусы после regen, жалобы), выкладка гейтов не ломает вход/загрузку |
| **№2** | После волны 2 | мобильная навигация, меню, фильтры, «запомнить меня», заметки, live-состояние |
| **№3** | После волны 4 | пагинация комментариев, скорость ленты, индексы (план запроса), API |
| финальная | После волны 5 | полный smoke §7.3 + `TODO.md` (HTTPS) отдельно |

Если удобнее один перенос — делаем одну точку после волны 3 (накопленный результат волн 0–3), но тогда фиксы безопасности ждут 4–5 вечеров.

---

## 8. Вне объёма / отложено осознанно

| Что | Почему |
|---|---|
| **B11** | Дефекта нет (см. §2) |
| **T5, T6** | Информационные; действия не требуются (артефакты уже в `.gitignore`) |
| **V11** полностью | Нужен ручной прогон по брейкпоинтам на живых данных; фиксируем в `TODO.md` вместе с мобильной адаптацией поста |
| **S2** (генерация TS-типов) | Дорогая инфраструктура (L); правило «props = interface + контракт + тест» уже работает; вернуться после волны 4 |
| **B18** полная миграция JSON:API | По решению D-6: сейчас — ADR-отклонение, миграция — отдельно |
| **F8** (сторы → runes) | Латентно, только читаемость; попутно с 4.5 |
| **F4** (реактивность `t`) | Переключателя языка в UI нет; закрыть в 4.8 |
| **D6/D7/D8** в полном объёме (WSL2) | Смена окружения разработки; минимум — в 5.3 |
| **HTTPS на стенде** | Уже в `TODO.md` (высокий приоритет), не из этого ревью; но после него `SESSION_SECURE_COOKIE=true` (D11) |
| **k6/нагрузка, Sentry, бэкапы** | Вне ревью, отдельные фазы |

---

## 9. Риски плана

| Риск | Где | Как снижаем |
|---|---|---|
| Форматирование 208 `.svelte` даст огромный diff и конфликты с текущими правками | 0.7 | отдельный «no logic» коммит **первым** в волне 0; скоуп только `.svelte`, `ui/*` не трогаем |
| `solarized`/`gruvbox` после пересчёта перестанут быть «каноническими» | 3.5 (D-5) | фиксируем новые значения в ADR-0022 с указанием, что это правка ради AA |
| Миграция partial unique на жалобы упадёт, если в данных уже есть дубли | 1.4 | перед индексом — чистка дублей в той же миграции (`distinct on`) + `pg_dump` перед выкладкой |
| Индексы под сортировки на большой таблице блокируют запись | 4.4 | в миграции — `CREATE INDEX` (не concurrent на dev), на стенде — окно, при росте — `CONCURRENTLY` вручную |
| Удаление Dashboard заденет 8 фич-тестов и E2E-хелперы | 2.8 (D-4) | строгий порядок из батча; сначала тесты и хелперы, потом маршрут; прогон полный |
| `PostController` → сервисы ломает сортировку сайдбара | 4.5 | до рефактора — закрепить поведение тестами `SidebarTagsTest`/`PostPagesTest`, рефактор без изменения props |
| Runtime-конфиг Reverb ломает dev real-time | 5.1 | `window.__REVERB__` с фолбэком на `import.meta.env` (dev остаётся как сейчас) |
| Правки в мастер-документах (`TZ_DEVELOPER.md`, ADR, SPEC) | D-3, D-5, D-6 | только по явному согласию (вопросы §6) |
| Долгий полный прогон тестов (9 мин на хосте) тормозит итерации | всё | точечные `--filter` после каждого батча, полный — на батч/волну |

---

## 10. Приложение A. Карта покрытия: каждое замечание → батч

| Волна 0 | Волна 1 | Волна 2 | Волна 3 | Волна 4 | Волна 5 |
|---|---|---|---|---|---|
| 0.1: T9, B9 | 1.1: B16, (§3.2, §3.3) | 2.1: V0, V17 | 3.1: V1, (§3.7) | 4.1: B1 | 5.1: D9, D10, V20 |
| 0.2: T1, PS1–PS13, S5 | 1.2: B15 | 2.2: V13, V14 | 3.2: V3, S3 | 4.2: B2, B7 | 5.2: D11, D12, D13, D14, D18 |
| 0.3: B13, T7№1 | 1.3: B19 | 2.3: F10, V12.2, F11, F12, V12.7, (§3.8, §3.14) | 3.3: V4, F16 | 4.3: B14, B17 | 5.3: D1, D2, D4, D5, D6, D7, D8, D16, D17 |
| 0.4: T7№2 (D-3) | 1.4: B20 | 2.4: F17 | 3.4: F14, F15 | 4.4: B6 | 5.4: D3 |
| 0.5: T7№3–5 | 1.5: B4, B5, B22 | 2.5: V16, V2, (§3.1) | 3.5: V5, V18 (D-5) | 4.5: B3, F5, (§3.5) | |
| 0.6: T4, S1 | 1.6: B21, B24, (§3.5) | 2.6: F1, F2, F3, F13, F9 | 3.6: V7 | 4.6: B10, F6, (§3.13, §3.15) (D-1) | |
| 0.7: T2 | 1.7: B12, D19a, (§3.4) | 2.7: V6, V12.1, V12.5, V12.6 | 3.7: V8 | 4.7: B18, B8, (§3.6) (D-6) | |
| 0.8: T3 | | 2.8: V9, V19, S4, T10, (§3.10, §3.12) (D-4) | 3.8: V15, (§3.11) | 4.8: F4, F7, F8, F18 | |
| | | | 3.9: V10, V12.3, V12.4, (§3.9) | | |
| | | | 3.10: V11 | | |

**Не требуют работ:** B11 (опровергнуто), T5, T6 (информационно). **Отложено:** S2, V11-полностью, B18-полностью, F8/F4 (в 4.8).

Карта сверена с нумерацией ревью: **V0–V20** (V12 — с подпунктами 1–7), **F1–F18**, **B1–B24**, **T1–T10**, **S1–S5**, **D1–D19** — ни одно замечание не потеряно.

---

## 11. Что нужно от вас, чтобы начать

1. Согласовать объём и порядок волн (можно ограничиться волнами 0–2, остальное — позже).
2. Ответить на 7 вопросов §6 (или сказать «делай по рекомендациям»).
3. Подтвердить контрольную точку выкладки: после волны 1 (рекомендуется) / после волны 3 / одна в конце.

После этого начинаю с волны 0, батч за батчем, с отчётом по каждому: что изменено, какие гейты зелёные, что осталось.
