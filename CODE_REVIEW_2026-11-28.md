# Ревью вёрстки и кода — `larabooru`

**Дата:** 2026-11-28
**Проект:** `larabooru.develop/` (Laravel 13 + Inertia 3 + Svelte 5 + Tailwind 4 + PostgreSQL 16)
**Окружение ревью:** хост (Windows) + **Docker-стенд** (`docker compose`: app/nginx/postgres/redis/horizon/reverb/vite/mailpit; отдельно prod-контур `:8001`)
**Объём:** 300 PHP-файлов в `app/`, 208 `.svelte` + 67 `.ts`, 43 Inertia-страницы, 146 файлов Pest-тестов, 9 Playwright-спек
**Связанные документы:** `CODE_REVIEW_2026-11-23.md` (аудит безопасности), `CODE_REVIEW_REMEDIATION_PLAN_2026-11-23.md`, `docs/props-contract.md`, `docs/design/modals/SPEC.md`

---

## 0. Как читать отчёт

| Обозначение | Значение |
|---|---|
| **P0** | Блокирует приёмку/CI или ломает пользовательский сценарий. Чинить до следующего релиза. |
| **P1** | Заметно влияет на UX, доступность или поддерживаемость. Планировать в ближайшие 1–2 итерации. |
| **P2** | Гигиена кода, консистентность, «долг» — по мере сил. |
| **S / M / L** | Оценка трудозатрат: до 15 минут / до 2 часов / больше половины дня. |
| `путь:строка` | Путь от корня `larabooru.develop/`, номера строк — на момент ревью (коммит `7141f31`). |

Замечания сгруппированы по зонам: **V** — вёрстка/доступность, **F** — фронтенд-код, **B** — бэкенд-код, **T** — тесты/CI/инструменты, **S** — сквозные (i18n, контракты, дублирование), **D** — Docker/эксплуатация (§11).

Аудит безопасности от 2026-11-23 **не дублируется**: если вопрос уже закрыт там — он здесь не повторяется; если остался — стоит пометка «известно, см. аудит 2026-11-23». Исключение — два пункта, которых в том аудите не было: B15 (2FA для API-токенов) и B16 (комментарий через API без проверки видимости).

---

## 1. Резюме

Проект зрелый для стадии активной разработки: единый дизайн-код на shadcn-svelte, продуманные Action/Service-слои, широкое покрытие Pest-тестами, аккуратные комментарии «почему так, а не иначе». Основные риски сейчас **не в бизнес-логике, а в контроле качества, мобильном UX и доступности**:

1. **Тестовый набор красный, PHPStan красный, Pint красный.** Полный `php artisan test`: 5 failed / 728 passed на хосте (735 passed в контейнере). PHPStan уровня 7: 13 ошибок (и локально он вообще падает из-за общего кэша `%TEMP%\phpstan` с соседним проектом). Pint: 12 файлов. Все шаги в CI блокирующие — пайплайн не может быть зелёным, `composer test` не проходит. Два падения тестов — реальные баги (аналитика просмотров и контракт события), три — устаревшие тесты.
2. **На мобильных нет навигации.** Вся навигация (Posts/Tags/Forum/Pools, «Модерация») скрыта в шапке до `lg`, а в сайдбаре только поиск и теги: с телефона в разделы и админку попасть нельзя вообще.
3. **Вёрстка Svelte не форматируется автоматически.** `vp fmt` не обрабатывает `.svelte` (208 файлов), поэтому в шаблонах уже накопились сбитые отступы и «ручные» переносы. `npm run check` при этом зелёный — гейт этого не видит.
4. **Доступность системно проседает на каркасе:** нет skip-link, на ключевых страницах (`posts/Show`, `tags/Show`, все `auth/*`) нет `h1`, главное изображение поста отдаётся с `alt=""`, фокус-ринг в светлой теме практически невидим (≈1.5:1), а все 7 именованных цветовых схем (nord, dracula, solarized, gruvbox, catppuccin, tokyo-night, rose-pine) имеют хотя бы одну текстовую пару ниже WCAG AA.
5. **Модалки расходятся с собственной дизайн-спекой** (`docs/design/modals/SPEC.md`): overlay без blur, радиус/паддинги/`max-height` другие, кнопка ✕ ~24px вместо 44px, нет автофокуса первого поля и `fieldset disabled` на время отправки.
6. **Есть функциональные баги, которые видит пользователь:** кнопка «Загрузить» на главной показывает сырой ключ `posts.upload`; счётчик «Скрытые» ведёт на страницу, которая фильтр не применяет; счётчик «Пользователи» ведёт гостя в админку; заметки на постере смещены относительно картинки; на видео-постах редактор заметок получает URL видео; меню аккаунта не закрывается после перехода; бейдж непрочитанных ЛС не обновляется в реальном времени; «Применить» в ленте сбрасывает быстрый фильтр; комментарии грузятся целиком без пагинации (веб и API).
7. **Дублирование логики** в трёх местах (построение ссылок тегов в `PostController`, `HandleInertiaRequests`, `SidebarTags.svelte`), в двух местах — типы и URL постов (`id` vs `ulid`), и ~20 КБ мёртвых компонентов (`AppHeaderLayout`, `AppHeader`, `NavMain`, `NavFooter`, `NavUser`, `AuthCardLayout`, `AuthSplitLayout`).
8. **Две дыры, которых не было в аудите 2026-11-23:** API-токены обходят второй фактор (B15) и комментарий через API создаётся без проверки видимости поста (B16). Плюс домен: перегенерация превью публикует скрытый пост (B19), один пользователь может автоскрыть пост тремя жалобами (B20), `retry_after` меньше таймаута видео-джобы (B21).
9. **Docker-стенд (проверено вживую):** dev-стек на Windows отдаёт страницы за 5–17 с (boot 16 с, тесты 25 мин) из-за bind mount; первый `up -d` падает — Redis не поднимается после жёсткого завершения (повреждён AOF, чинится только `redis-check-aof`); **в стеке нет планировщика**, поэтому ночные задачи (пересчёт счётчиков, аналитика, очистка temp) не выполняются и `post_count` у тегов равен 0; prod-контур запущен из **стейл-образа** (внутри старый код и `moebooru-local-key`); клиентский Reverb-конфиг запекается в бандл из `.env.example` (dev-ключ + `localhost:8080`) и в prod не совпадает с сервером; CSP `connect-src 'self'` блокирует WS на отдельном порту; Pint на хосте с `--parallel` даёт ложный зелёный.

В отчёте **103 замечания** (V — верстка/доступность, F — фронтенд, B — бэкенд, T — тесты/инструменты, S — сквозные, D — Docker/эксплуатация), у каждого — конкретное место, доказательство и рекомендация; в конце — приоритетный план по волнам.

**Оценка по зонам:**

| Зона | Оценка | Комментарий |
|---|---|---|
| Каркас и навигация | ❌ 2/5 | На мобильных нет навигации; мёртвый header-вариант, нет skip-link, шапка внутри `<main>` |
| Страницы постов | ⚠️ 3/5 | Функционально полные, но нет `h1`, `alt=""`, сырые ISO-даты, смещённые заметки, unbounded-комментарии |
| Теги/артисты/пулы | ⚠️ 3/5 | Хорошие формы, слабый a11y у автокомплита, inline-цвета вне токенов |
| Форум/DM/профиль | 🟡 4/5 | Аккуратные списки, есть мелкие проблемы с локалями дат и кнопкой блокировки темы |
| Админка/настройки | 🟡 4/5 | Плотные, но читаемые таблицы и формы; две формы с независимым сохранением |
| UI-примитивы | ⚠️ 3/5 | Порты bits-ui аккуратные, но контраст токенов, Svelte 4-сторы и кастомный dropdown без клавиатуры |
| Бэкенд-домен | 🟢 4/5 | Хорошие границы, но `PostController` на 719 строк, 13 ошибок PHPStan, баг в аналитике |
| Тесты/CI | ❌ 2/5 | Тестов много, но набор красный, CI-гейты красные/не покрывают Svelte и i18n |
| Docker/эксплуатация | ❌ 2/5 | Стек медленный, Redis не восстанавливается, нет планировщика, prod-образ стейл, real-time в prod не настроен |
| i18n | 🟡 4/5 | 604 ключа, паритет ru/en идеальный; один пропуск и «слепые зоны» проверки |

---

## 2. Что фактически запускалось

| Команда | Результат | Вывод |
|---|---|---|
| `npx svelte-check --tsconfig ./tsconfig.json` | ✅ 0 ошибок, 0 предупреждений | Типы Svelte/TS в порядке |
| `npx tsc --noEmit` | ✅ exit 0 | Строгий TS проходит |
| `./vendor/bin/pint --test` (без `--parallel`) | ❌ **12 файлов, 616 проверено** | См. T9: локальный прогон с `--parallel` дал ложный `exit 0` |
| `pint --test --parallel` в контейнере | ❌ 12 style issues | Подтверждает T9; CI запускает без `--parallel` → красный |
| `npx vp check` | ✅ 58 файлов отформатировано, 290 — без lint-ошибок | ⚠️ **`.svelte` не входит ни в fmt, ни в проверку формата** (см. T2) |
| `./vendor/bin/phpstan analyse` | ❌ internal error | Падает из-за общего кэша с проектом `moebooru` (см. T1) |
| `phpstan` с локальным `tmpDir` | ❌ **13 ошибок** (level 7) | Список — приложение A. CI-шаг блокирующий → гейт красный |
| `php artisan app:check-translations` | ❌ 1 ключ | `posts.upload` отсутствует в ru и en (см. S1) |
| `php artisan test --testsuite=Unit` | ✅ 7 passed | — |
| `php artisan test` на хосте | ❌ **5 failed, 7 skipped, 728 passed** (3663 assertions, 520 с) | Причины — T7 |
| `docker compose exec app php artisan test` | ❌ **5 failed, 0 skipped, 735 passed** (3685 assertions, **1488 с**) | Те же 5 падений; в 2.9 раза медленнее (D7) |
| `docker compose exec vite npm run build` | ✅ собрано за **2 м 3 с** | Wayfinder — 84 с из 123 с (D8) |
| `docker build --target assets` (чистый контекст) | ✅ собрано за 15 с | Бандл получает dev-значения `VITE_*` (D9) |
| Playwright-прогон `entity-modals` | ⛔ не завершён | Dashboard отменён, а спека ждёт `/dashboard` после логина; редирект — `/` (T10) |
| Браузерный smoke (Playwright, вручную) | ✅/⚠️ | Страницы рендерятся, real-time в dev доставляет события; CSP и меню — дефекты (V13, V20, D9–D10) |
| `npm run e2e` (полный набор) | ⛔ не запускался до конца | Стек медленный + хелперы устарели (D6, T10) |

> **Важно:** локально PHPStan не работает вообще — это не «0 ошибок», а «не смог стартовать». Проверка с изолированным кэшем показала 13 реальных ошибок. Подробности и рецепт — T1 и приложение A/B.
>
> **Важно 2:** полный прогон Pest дал 5 падений — это не «флаки окружения», а расхождения кода и тестов (разбор — T7). В контейнере те же 5 падений, но прогон идёт 25 минут.
>
> **Важно 3:** Pint на хосте с `--parallel` вернул `exit 0`, хотя проверка без `--parallel` и в контейнере показывает 12 нарушений — ложный зелёный (T9). Все проверки продублированы на Docker-стенде: см. §11.

---

## 3. P0 — блокеры

### V0. На мобильных нет основной навигации (critical)

**Что видно:**

- `resources/js/components/AppSidebarHeader.svelte:120` — вся навигация по разделам в шапке: `<nav class="ml-2 hidden items-center gap-0.5 lg:flex">`, т.е. скрыта до 1024px. Внутри же и дропдаун «Модерация» (`:135-165`).
- `resources/js/components/AppSidebar.svelte:59-61` — в сайдбаре только `<SidebarTags />` (поиск и теги), навигации там нет; футер сайдбара скрыт (`:63`, `hidden lg:block`).

Итог: на телефоне и планшете (<1024px) бургер открывает панель с поиском и облаком тегов — ссылок на `/posts`, `/tags`, `/forum`, `/pools` нет вообще, а модератор/админ не может попасть в `/admin/*` с телефона (раздел «Модерация» скрыт вместе с nav). Единственный путь — вручную ввести URL.

**Рекомендация (M):** вынести оба массива (`contentNav`, `moderationNav`) в общий модуль (например `resources/js/lib/navigation.ts`) и рендерить их ещё и в мобильной панели сайдбара (`lg:hidden`-группа внутри `AppSidebar`, компонент `NavMain.svelte` для этого уже существует, но не используется). Проверка: на 375px бургер → видны Home/Posts/Tags/Forum/Pools и «Модерация» по тем же правам, что в шапке.

---

### T7. Тестовый набор красный: 5 падений, из них 2 — реальные баги

Полный прогон `php artisan test`:

```
Tests:    5 failed, 7 skipped, 728 passed (3663 assertions)
Duration: 520.76s
```

| # | Тест | Что упало | Диагноз |
|---|---|---|---|
| 1 | `Tests\Feature\Analytics\AnalyticsTest > page views are tracked only for public inertia pages` | `posts.viewed.subject_id` = `null`, ожидался `id` поста | **Баг кода.** `app/Http/Middleware/TrackPageView.php:34-38`: маршрут `posts/{post}` объявлен без implicit binding (`routes/web.php:61`), поэтому `$request->route()->parameter('post')` — строка, а не модель; `instanceof Model` = false → `subject_id` и `post_ulid` всегда `null`. Аналитика просмотров постов не работает. |
| 2 | `Tests\Feature\Broadcast\BroadcastEventsTest > every event uses the channel and payload keys of the contract` | payload `CommentPosted` содержит `parent_ulid` (+5-й ключ), контракт/ADR-0021 — нет | **Расхождение контракта.** `App\Events\CommentPosted` расширили полем ответа, но `docs/adr/0021-realtime-event-payloads.md` и тест не обновлены. Клиент (`posts/Show.svelte:172`) это поле уже использует. |
| 3 | `Tests\Feature\ExampleTest > root renders the Dashboard Inertia page` | компонент `posts/Index` вместо `Dashboard` | **Устаревший тест** из starter kit: `/` давно отдаёт ленту (`HomeController`), а от Dashboard отказались. Удалить тест (S4). |
| 4 | `Tests\Feature\Pages\HomeModesTest > home renders booru counter…` | `AppSetting::get('home_mode')` = `null` | **Тест и валидация разошлись.** `UpdatePlatformSettingsRequest.php:28-38` требует `media_preview_size`, `media_full_quality`, `media_image_limit`, `media_video_limit` (`required`), а тест шлёт только `home_mode` → редирект с ошибками, настройка не сохраняется. Либо тест обновить (слать полный payload), либо разрешить частичное обновление (`sometimes`). |
| 5 | `Tests\Feature\Posts\PostTagStatsTest > post page sidebar shows global tag statistics…` | 2 вместо 3 | **Ожидание теста против логики.** `PostController::sidebarTags()` (`:534-535`) для гостя отдаёт `safe_post_count` (2 из 3 постов safe), тест ждёт общее число (3). Нужно зафиксировать поведение: либо «гостю только safe», либо «на странице поста — все посты». |

**Почему это P0:** CI-шаг `php artisan test --coverage --min=70` блокирующий; при этом `docs/PROGRESS.md` сообщает «636 passed (2026-11-25)» и «все 74 замечания закрыты» — фактически набор красный, а один из багов (аналитика) пользовательский.

**Прогон в контейнере** (Docker-стенд, см. §11) даёт те же 5 падений, но другие цифры: **5 failed, 0 skipped, 735 passed (3685 assertions), 1488 с**. На хосте было 728 passed и 7 skipped — те же 7 тестов в Linux-контейнере выполняются, т.е. на Windows они пропускались из-за окружения (медиа/temp). Для приёмки считать эталоном контейнерный прогон: 5 падений воспроизводятся в обоих окружениях.

**Рекомендация (S):** починить 1 и 2 (код/ADR), обновить 3-5 (тесты), добиться зелёного полного прогона и только потом считать фазу закрытой; в PR-чеклисте — команда полного прогона, а не только `--filter`; прогонять в контейнере (Linux), а не на Windows-хосте.

---

### T1. PHPStan не запускается локально и красно на level 7 (CI-гейт)

**Что видно:**

```
$ ./vendor/bin/phpstan analyse --no-progress
Internal error: "phar://D:/Work folder/Orphen/AI Projects/moebooru/moebooru.develop/vendor/phpstan/phpstan/phpstan.phar/
vendor/ondrejmirtes/better-reflection/src/SourceLocator/SourceStubber/../../../../../jetbrains/phpstorm-stubs/standard/standard_10.stub"
is not a file while analysing file .../larabooru.develop/app/Services/ImageProcessing/ImageService.php
```

**Причина:** `phpstan.neon` не задаёт `tmpDir`, поэтому PHPStan 2.x использует общий `%TEMP%\phpstan\cache` и переиспользует DI-контейнер, скомпилированный в соседнем проекте `moebooru` (тот же phar, те же версии). Пути к стабам внутри контейнера указывают на чужой phar. Кэш общий — воспроизводится стабильно.

**Что ещё важнее:** если кэш изолировать, анализ доходит до конца и даёт **13 ошибок level 7** (приложение A). В `.github/workflows/tests.yml` шаг `PHPStan (static analysis, level 7)` — блокирующий, значит пайплайн не может быть зелёным.

**Рекомендация (S):**

1. В `phpstan.neon` добавить локальный кэш:

```neon
parameters:
    tmpDir: build/phpstan
    level: 7
```

2. Разобрать 13 ошибок (приложение A). Для двух `toIso8601String()` — это, похоже, ложные срабатывания larastan (касты `edited_at => datetime` в моделях есть) — достаточно `// @phpstan-ignore method.nonObject` с комментарием или baseline.
3. В CI добавить `php artisan app:check-translations` (см. T4) и кэш PHPStan по `build/phpstan`.

**Проверка после правки:** `./vendor/bin/phpstan analyse --no-progress` → `[OK] No errors` в чистом кэше.

---

### T2. `.svelte` не форматируется: шаблоны деградируют, гейт этого не видит

**Что видно:** `vp check` сообщает «All 58 files are correctly formatted». В проекте — 208 `.svelte` и 67 `.ts`. Прямая проверка:

```
$ npx vp fmt --check resources/js/components/AppSidebarHeader.svelte
Expected at least one target file. All matched files may have been excluded by ignore rules.
```

То есть форматтер Svelte **игнорирует полностью**. Как следствие, в шаблонах копится «ручное» форматирование:

- `resources/js/components/AppSidebarHeader.svelte:12` — `import ShieldOff ...` без отступа (выбивается из блока импортов);
- `resources/js/pages/posts/Index.svelte:222-224` — закрывающий `</div>`, комментарий и `<div>` идут с разными отступами, из-за чего шапка страницы читается как «поехавшая»;
- `routes/web.php:127` — две регистрации маршрутов в одной строке (`tags/aliases` + `tag-aliases`);
- `routes/web.php:253` — `Route::patch('dmails/...')` начинается с нулевого отступа.

Pint это не ловит в `.svelte` (а `routes/web.php` — ловит, и падает, см. T9); ESLint/oxlint — тоже не видят шаблоны.

**Рекомендация (M):**

1. Добавить Prettier + `prettier-plugin-svelte` и `prettier-plugin-tailwindcss` (или дождаться поддержки Svelte в `vp fmt` и явно включить `.svelte` в `fmt.ignorePatterns`-исключения). Минимальный вариант:

```jsonc
// package.json
"format": "prettier --check \"resources/js/**/*.{svelte,ts}\"",
"format:fix": "prettier --write \"resources/js/**/*.{svelte,ts}\""
```

2. В `vite.config.ts` (`fmt`/`lint`) убрать `.svelte` из неявных исключений и добавить шаг в CI.
3. Точечно поправить 4 места выше, чтобы «эталон» был чистым.

---

### T4. Проверка переводов не входит в CI, а найденный пропуск виден пользователю

`php artisan app:check-translations` → `ru: нет 1 ключей — posts.upload`, `en` — то же.

Ключ используется в `resources/js/pages/Home.svelte:49` — это кнопка «Загрузить» на главной в режиме счётчика. `translate()` при отсутствии ключа возвращает **сам ключ** (`resources/js/stores/locale.ts:36`), поэтому пользователь видит кнопку с текстом `posts.upload`.

Дополнительно: шага проверки переводов в `.github/workflows/tests.yml` нет, хотя команда для этого и написана (`app/Console/Commands/CheckTranslations.php:13-14` прямо предлагает «можно ставить в CI отдельным шагом»).

**Рекомендация (S):** добавить ключ в `lang/ru/posts.php` и `lang/en/posts.php` (например, `'upload' => 'Загрузить'` / `'Upload'`) и шаг `php artisan app:check-translations` в CI после Pint.

---

### B1. Комментарии на странице поста и в API грузятся без пагинации

**Веб:** `app/Http/Controllers/PostController.php:116`

```php
'comments' => CommentResource::collection($post->comments()->with(['user', 'parent'])->oldest()->get())->resolve(),
```

**API:** `app/Http/Controllers/Api/V1/CommentController.php:33-46` — то же, `->get()` без `cursorPaginate`.

Для популярного поста с несколькими тысячами комментариев это: тяжёлый запрос + передача всех комментариев в Inertia-props + рендер всех узлов в `CommentList` (там ещё и `repliesOf()` вызывается дважды на корень, `resources/js/components/comments/CommentList.svelte:59-60,121-123`). Память/время растут линейно, страница «умирает» на мобильных.

**Рекомендация (M):**

1. В вебе — пагинация/«показать ещё»: отдавать первые N (например, 50) + курсор; в `Props` добавить `commentsMeta`.
2. В API — `cursorPaginate` (ADR-0009 требует cursor-пагинацию) и `links`/`meta` в документе.
3. На клиенте — мемоизировать `repliesOf` через `$derived` (Map от `parent_ulid`), а не фильтровать массив дважды на каждый корень.

---

### B2. Все переводы уходят в каждом Inertia-ответе

`app/Http/Middleware/HandleInertiaRequests.php:63`

```php
'translations' => fn (): array => $this->translations(app()->getLocale()),
```

Замер: **604 ключа, ≈42.7 КБ JSON** на каждый ответ (ru+en сливаются, `loadTranslations()` читает файлы через `require`). Плюс на каждом запросе выполняются запросы shared-props: `tagColors` (`:57`), `sidebarTagsGlobal` (`:61`, отдельный запрос тегов), `notifications` (2 запроса), `dmails` (1 запрос) — даже для гостя, даже для страницы 404.

**Рекомендация (M):**

1. Кэшировать плоский словарь в `Cache` с ключом `translations:{locale}` и сбрасывать в `App\Console\Commands`/деплое (или по mtime файлов).
2. Отдавать словарь через `Inertia::optional()`/`defer` и подгружать один раз (клон Inertia `once`), а не в каждом ответе.
3. `tagColors` — тоже кэш (меняется только из админки).
4. `notifications`/`dmails`/`sidebarTagsGlobal` — сделать `optional` (загружать по требованию на страницах, где есть колокольчик/сайдбар), либо `defer` с группировкой.

---

## 4. Вёрстка и доступность

### V1. Нет skip-link и нет `h1` на ключевых страницах

**Skip-link отсутствует во всём фронтенде** (поиск по `skip|перейти к содержимому` — 0 совпадений). При этом в каркасе есть `header`, `nav`, `main` (`resources/js/components/ui/sidebar/SidebarInset.svelte:8`), то есть клавиатурному пользователю нужно пройти всю шапку и сайдбар, чтобы добраться до контента.

**`h1` нет на 9 страницах из 43:**

| Страница | Что вместо заголовка |
|---|---|
| `resources/js/pages/posts/Show.svelte` | `<span>` с ULID/статусом; разделы начинаются с `h2` (`:445`, `:524`, `:544`) |
| `resources/js/pages/tags/Show.svelte` | `TagPill` + мета-строка; первый заголовок — `h2` (`:88`) |
| `resources/js/pages/auth/*.svelte` (7 файлов) | `CardTitle` рендерит `<h3>` (`resources/js/components/ui/card/CardTitle.svelte:14`), т.е. документ начинается с `h3` |

**Почему плохо:** нарушена иерархия заголовков (WCAG 1.3.1/2.4.1, 2.4.6), скринридер не может быстро перейти к содержанию, поисковики не видят заголовок страницы.

**Рекомендация (S):**

1. В `AppLayout`/`SidebarInset` добавить skip-link первым элементом:

```svelte
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:p-2 focus:bg-background">{$t('common.skip_to_content')}</a>
```

и `id="main"` на `<main>`.
2. `posts/Show`: название поста/«Пост #id» в `<h1>` (или хотя бы `sr-only h1`).
3. `tags/Show`: имя тега в `<h1>`.
4. Auth-страницы: в `AuthCardLayout`/`AuthSimpleLayout` рендерить заголовок как `<h1>` (проп `as`/`headingLevel`), либо не использовать `CardTitle` для заголовка страницы.

---

### V2. Главное изображение поста с пустым `alt`

`resources/js/pages/posts/Show.svelte:303-308`

```svelte
<img src={media} alt="" class="mx-auto block h-auto max-h-[80vh] w-auto max-w-full object-contain" ... />
```

Для имиджборда изображение — основной контент, а не декор. `alt=""` исключает его из дерева доступности.

Там же: `AppHead title={post.ulid}` (`:250`) — заголовок вкладки = ULID (например, `01JCX...`), что бесполезно в истории браузера и при шаринге. В `PostCard.svelte:54` и `:39` — тоже `alt=""` у превью (для сетки допустимо как декор, но ссылка-карточка тогда должна иметь `aria-label` с осмысленным описанием, сейчас имя ссылки складывается из бейджей «safe»/«3»).

**Рекомендация (S):**

1. `alt` для главного медиа: осмысленный текст из тегов/описания, e.g. `placeholder={post.tags.slice(0,3).map(t => t.name.replace(/_/g,' ')).join(', ')}`; фолбэк — `"Пост #" ~ post.id`.
2. `AppHead title` — «Пост #ID — теги» или первые теги, а не ULID.
3. Для `PostCard` — `aria-label` на ссылке (`Пост #id, рейтинг …`).

---

### V3. Сырые ISO-даты в интерфейсе

`resources/js/pages/posts/Show.svelte:258`

```svelte
<span class="text-muted-foreground">{$t('common.created_at')}: {post.created_at ?? '—'}</span>
```

`created_at` приходит строкой `2026-11-28T18:04:11+00:00` (в `CommentResource`/`PostTagHistoryResource` форматирование в ISO8601). В шапке поста и в блоке «Автор» (`:372`) дата выводится как есть, хотя ниже, в карточке автора, используется `relativeTime()` (`:359`). Пользователь видит машинную строку и разный формат на одной странице.

Там же: `CommentList` форматирует даты через `new Date(value).toLocaleString()` без локали (`resources/js/components/comments/CommentList.svelte:28-29`), т.е. дата зависит от локали браузера, а не приложения.

**Рекомендация (S):** единый хелпер `formatDateTime(value, locale)` рядом с `relativeTime()` (Intl с `ru-RU`/`en-US` из `page.props.locale`) и `<time datetime={...}>` вместо `<span>` — заодно семантика.

---

### V4. Модалки расходятся с согласованной спекой

Спека: `docs/design/modals/SPEC.md` (§2 анатомия, §3 поведение, §5 доступность). Факт — `resources/js/components/modals/EntityModal.svelte`:

| Параметр | Спека | Реализация |
|---|---|---|
| Overlay | `rgba(9,9,11,.46)` + `backdrop-filter: blur(1.5px)` | `bg-black/50`, без blur (`:96`) |
| Радиус окна | 14px | `rounded-lg` = `var(--radius)` = 10px (`:101`) |
| `max-height` | `calc(100vh - 48px)` | `max-h-[92dvh]` (`:100`) |
| Body padding/gap | 18/20px, gap 14px | `px-5 py-4`, `gap-0` (`:126`) |
| ✕ | 28×28, зона нажатия 44 | `p-1` + 16px иконка ≈ 24×24 (`:115-123`) |
| Подзаголовок | 12.5px muted | `DialogDescription` = `text-sm` (14px) |
| Автофокус первого поля | да | нет (bits-ui фокусирует первый фокусируемый — кнопку ✕) |
| `fieldset disabled` на submit | да | нет (блокируются только кнопки футера) |
| Фокус на первое поле с ошибкой 422 | да | нет |

При этом сама обёртка хорошая (dirty-guard, размеры, мобильный лист) — расхождение именно в деталях, которые спека фиксировала.

**Рекомендация (M):** привести `EntityModal` к спеке (overlay/blur, радиус 14px, паддинги, ✕ 44px), добавить `autofocus` на первое поле (проп или `onMount` + `querySelector('input,textarea,select')`), оборачивать `children` в `<fieldset disabled={processing}>` и фокусировать первое поле с ошибкой по `form.errors`.

---

### V5. Контраст токенов тем не проходит WCAG AA

Токены: `resources/css/app.css`. Фокус-ринг в светлой теме: `--ring: oklch(0.87 0 0)` (`:83`) — это очень светлый серый (L\*=87 ≈ `#d6d6d6`), на белом фоне контраст ≈ **1.45:1** (норма для нетекстового UI — 3:1). При этом `Input`, `Textarea`, `Radio` используют `ring-ring/50` (`resources/js/components/ui/input/Input.svelte:17`, `textarea/Textarea.svelte:19`, `radio/Radio.svelte:34`) — то есть ещё и 50% прозрачности, ≈1.2:1. Фокус клавиатурой визуально почти не виден.

Расчёт контраста по схемам (ADR-0022; чем меньше — тем хуже, порог AA 4.5:1 для обычного текста):

| Схема | Пара | Контраст |
|---|---|---|
| solarized (light) | muted-foreground на card | **2.18** |
| solarized (dark) | muted-foreground на card | **2.42** |
| solarized (light) | muted-foreground на background | **2.48** |
| solarized (dark) | muted-foreground на background | **2.79** |
| dracula (dark) | muted-foreground на background | **3.03** |
| solarized (dark) | destructive-foreground на destructive | **3.25** |
| solarized (light) | primary-foreground на primary | **3.41** |
| rose-pine (light) | primary-foreground на primary | **3.47** |
| nord (light) | primary-foreground на primary | **3.50** |
| nord (dark) | destructive-foreground на destructive | **3.55** |
| tokyo-night (light) | muted-foreground на background | **3.57** |
| rose-pine (light) | destructive-foreground на destructive | **3.84** |
| tokyo-night (light) | destructive-foreground на destructive | **3.89** |
| rose-pine (light) | muted-foreground на background | **4.02** |
| catppuccin (light) | primary-foreground на primary | **4.34** |
| catppuccin (light) | muted-foreground на background | **4.37** |

Вывод: `solarized` непригодна для продакшена в текущем виде (2.2–2.8:1 на приглушённом тексте — это подписи, метаданные, подсказки), `dracula`/`tokyo-night`/`rose-pine` — на грани. Кнопки (`primary-foreground` на `primary`) не проходят AA в 4 схемах. Из 7 именованных схем каждая имеет хотя бы одну текстовую пару ниже 4.5:1; базовая схема `default` по тексту проходит (muted ≈4.7:1), но проваливает контраст фокус-ринга.

**Рекомендация (M):**

1. Пересчитать палитры (например, через контраст-чекер APCA/WCAG) и зафиксировать минимум 4.5:1 для текста и 3:1 для UI-границ; для `solarized` затемнить `--muted-foreground` и `--primary`.
2. `--ring` в светлой теме — тёмный (например, `oklch(0.45 0 0)`), и убрать `/50` у фокуса полей, чтобы кольцо было видимым.
3. Добавить автоматическую проверку контраста темы (скрипт считает пары и падает на <4.5) — это дешевле, чем ловить глазами.

---

### V6. «Скрытые» и «Пользователи» на главной ведут не туда

`resources/js/pages/Home.svelte:24-25`

```js
{ key: 'users', ..., href: '/admin/users' },
{ key: 'hidden', label: $t('home.hidden_posts'), value: counters.hidden, href: '/posts?status=pending' },
```

- Гость и обычный пользователь видят ссылку «Пользователи» → `/admin/users`, которая для них закрыта (403/редирект). Ссылка должна либо не рендериться без права (`counters.users` — публичный счётчик), либо вести на публичную страницу.
- `href: '/posts?status=pending'` — `PostController::filters()` (`app/Http/Controllers/PostController.php:330-355`) **не читает `status`**, фильтр игнорируется, пользователь попадает на обычную ленту и думает, что «скрытые» = все посты.
- `counters.hidden` (`app/Http/Controllers/HomeController.php:48`) считает все посты со статусом ≠ `active` (`pending`/`flagged`/`deleted`) и отдаёт это число **гостям** — раскрытие объёма скрытого контента (мелочь, но в пару с ссылкой в админку выглядит как недоделка).

**Рекомендация (S):** `can` дополнить `view_admin_users` и `view_moderation_queue`; ссылку на «скрытые» вести на `/admin/flagged` (или добавить поддержку `status` в фильтр списка — но это меняет поведение ленты, лучше не надо); счётчик скрытых отдавать только стаффу.

---

### V7. Автокомплит тегов: listbox с кнопками внутри option

`resources/js/components/tags/TagInput.svelte:347-372`

```svelte
<ul id={suggestionListId} role="listbox" aria-label="...">
  {#each suggestions as suggestion, index (suggestion.id)}
    <li role="option" aria-selected={index === activeIndex}>
      <button type="button" ... onmousedown={...}>...</button>
    </li>
```

Проблемы:

1. `role="option"` не должен содержать интерактивных элементов (вложенная интерактивность) — axe/ARIA APG это флагует; клик/фокус ведёт себя непредсказуемо в скринридерах.
2. У `input role="combobox"` нет `aria-activedescendant` (`:300-303`), поэтому перемещение стрелками не озвучивается: пользователь не знает, какая подсказка активна.
3. `onblur` закрывает список через `setTimeout(..., 150)` (`:294-297`) — хрупкий паттерн; при медленном рендере список успевает закрыться до `mousedown`.
4. При достижении лимита `max` инпут становится `disabled` (`:304`), хотя пользователю нужно продолжать печатать/удалять теги.

**Рекомендация (M):** заменить внутренний `button` на `div`/`li` с `role="option"` + `tabindex="-1"`, добавить `aria-activedescendant={activeId}`, `id` на каждый option, отменять `mousedown` через `click` с `preventDefault`, а при лимите — не `disabled`, а `maxlength`/сообщение «достигнут лимит тегов».

---

### V8. Цвет тега — inline-стиль из админки, контраст не гарантирован

`resources/js/components/tags/TagPill.svelte:43,48`

```svelte
<Badge variant={category} style={categoryColor ? `color: ${categoryColor}` : undefined}>
```

Админ задаёт произвольный hex (`TagCategoryColor`), он подставляется как `color` поверх фона badge. Для светлых оттенков текст станет нечитаемым; inline-стиль обходит токены темы (в тёмной теме тот же hex может «провалиться»). Плюс `style` — единственное место в `components/`, где цвет ставится инлайном (остальное — Tailwind/переменные).

**Рекомендация (S):** валидировать цвет при сохранении (только hex; проверка контраста к фону badge из токена), применять через CSS-переменную `--tag-color` + `color-mix(...)`/границу, а не сырой `color`, либо красить не текст, а левую полоску/точку.

---

### V9. Дублирование и «мёртвые» лейауты/компоненты (~20 КБ)

Ни один из этих файлов не импортируется (проверено поиском по `resources/js/**`):

| Файл | Размер | Комментарий |
|---|---|---|
| `resources/js/layouts/app/AppHeaderLayout.svelte` | 676 B | вариант лейаута, который `app.ts:37-46` никогда не выбирает |
| `resources/js/components/AppHeader.svelte` | 10 999 B | импортируется только мёртвым `AppHeaderLayout` |
| `resources/js/components/NavMain.svelte` | 2 028 B | не импортируется |
| `resources/js/components/NavFooter.svelte` | 1 668 B | не импортируется |
| `resources/js/components/NavUser.svelte` | 2 036 B | не импортируется |
| `resources/js/layouts/auth/AuthCardLayout.svelte` | 1 579 B | не импортируется (используется только `AuthSimpleLayout`) |
| `resources/js/layouts/auth/AuthSplitLayout.svelte` | 1 536 B | не импортируется |

Итого ~20.5 КБ кода, который дублирует живую навигацию (`AppSidebarHeader.svelte` делает то же, что `AppHeader.svelte`) и может «разъехаться» с ней при следующей правке меню. `AppContent.svelte`/`AppShell.svelte` содержат ветку `variant === 'header'`, которая недостижима.

**Рекомендация (S):** удалить неиспользуемое (или осознанно вернуть header-вариант в `app.ts` и удалить sidebar-дубль). Добавить проверку мёртвого кода (`knip`/`svelte`-unused) в CI — сейчас ни tsc, ни oxlint не жалуются на неиспользуемые файлы.

---

### V10. Мелочи вёрстки, которые видит пользователь

| Место | Что не так | Рекомендация |
|---|---|---|
| `resources/js/components/AppSidebarHeader.svelte:216-223` | бейдж непрочитанных DMail показывает любое число (`1234`) и не имеет `max=99+`/`aria-label` («12 непрочитанных») | ограничить `99+`, добавить `aria-label` |
| `resources/js/components/AppSidebarHeader.svelte:140-147` | «Модерация ▾» — текстовый треугольник без `aria-hidden`, вместо иконки; при этом меню — `button`, а не `aria-haspopup="menu"` | иконка `ChevronDown`, `aria-haspopup="menu"` |
| `resources/js/components/AppSidebar.svelte:29-40` | «Repository», «Documentation» — жёстко английские, не переводятся; ссылка на `laravel.com/docs` не относится к проекту | вынести в `lang/*`, заменить на актуальные ссылки (README/репозиторий/доки проекта) |
| `resources/js/pages/Home.svelte:33` | `<h1>Larabooru</h1>` жёстко, хотя имя приложения есть в `page.props.name`/`VITE_APP_NAME` | брать из props |
| `resources/js/pages/Dashboard.svelte:1-49` | от Dashboard отказались, но маршрут, страница, заголовок главной (`common.dashboard` = «Панель управления») и breadcrumb остались | удалить остатки (S4) |
| `resources/js/components/tags/TagInput.svelte:339` | спиннер загрузки подсказок без `aria-live`/статуса | `role="status"` + текст «загрузка» |
| `resources/js/pages/posts/Show.svelte:324` | `♥`/`♡` как текст кнопки (рендер зависит от шрифта/эмодзи-набора) | иконка `Heart` из lucide |
| `resources/js/pages/posts/Show.svelte:569` | `{#each tagHistory as entry, index (index)}` — ключ по индексу | ключ по `entry.created_at + entry.user?.id` |
| `resources/js/components/tables/DataTable.svelte:65` | `{#each rows as row, index (index)}` — ключ по индексу (сортировка/фильтр ломают identity) | требовать `rowKey` или использовать `row.id` |
| `resources/js/components/ui/spinner/Spinner.svelte:14` | `animate-spin` без `role="status"`/`aria-label` и без учёта `prefers-reduced-motion` — вращение остаётся у пользователей с вестибулярными настройками | `role="status" aria-label="Загрузка"` + `motion-reduce:animate-none` |
| `resources/js/pages/posts/Index.svelte:224` | блок «быстрые фильтры» оказался внутри `<header>` страницы (отступы сбивают чтение) | вынести из `header` либо оставить, но выровнять разметку |

---

### V11. Адаптивность: что стоит перепроверить руками

Полноценный прогон по брейкпоинтам в рамках ревью не делался (нет запущенного стенда), но по разметке видны зоны риска:

1. `resources/js/pages/admin/settings/Index.svelte` (13.7 КБ, много групп полей) — стоит проверить `sm/lg` на реальных данных: подписи и поля, вероятно, «слипаются» (используется `grid gap-4` без `min-w-0` у колонок).
2. `resources/js/pages/forum/Show.svelte` (12.6 КБ) — длинные сообщения без `break-words`/`overflow-wrap`, возможен горизонтальный скролл на мобильном.
3. `resources/js/components/AppSidebarHeader.svelte:120` — контент-меню скрыто на `<lg`, доступ к разделам остаётся только через сайдбар (там поиск и теги). Для страниц без сайдбара (auth) это ок, но на мобильном «Модерация» и контент-меню не видны вообще — проверить, что это осознанно.
4. `resources/js/pages/posts/Show.svelte:288` — медиа `max-h-[80vh]` на мобильном в альбомной ориентации занимает почти весь экран вместе с шапкой.

---

### V12. Конкретные баги страниц

**V12.1. Кнопка блокировки темы форума подписана «Ответить»**

`resources/js/pages/forum/Show.svelte:158-161`

```svelte
{#if can.lock}
    <Button variant="outline" size="sm" onclick={toggleLock}>
        {topic.is_locked ? $t('forum.forum_reply') : $t('common.lock')}
    </Button>
{/if}
```

`toggleLock()` (`:113-119`) инвертирует `is_locked`, а при заблокированной теме кнопка показывает **«Ответить»**. Модератор нажимает «Ответить» и разблокирует тему; в `lang/ru/forum.php` ключа `unlock` вообще нет. Это прямой сценарий ошибки модератора.

**Рекомендация (S):** добавить `forum.unlock` («Разблокировать») / `common.unlock` в оба языка и использовать его.

**V12.2. Быстрые фильтры ленты — обычные `<a>`, а не Inertia `Link`**

`resources/js/pages/posts/Index.svelte:224-251` — три кнопки «Свежее / Лучшее за неделю / За месяц» рендерятся как `<a href={quickHref(...)}>` внутри `Button asChild`. Любой клик — полная перезагрузка документа: теряется SPA-переход, заново грузятся переводы/shared props, сбрасывается состояние сайдбара. Остальная навигация в проекте — через `Link`/`router`.

**Рекомендация (S):** заменить `<a>` на `Link` (или `router.get`) с `preserveScroll`.

**V12.3. Дублирующий механизм применения фильтра**

`resources/js/pages/posts/Index.svelte:157-189` — эффект с debounce 350 мс сам делает `router.get`, и рядом есть кнопка «Применить» (`:309`). При вводе тегов навигация происходит автоматически, кнопка становится лишней; при этом эффект не учитывает `sort`/`rating`, изменённые в селектах (они уходят только по кнопке). Пользователь не понимает, когда отбор применится.

**Рекомендация (S):** оставить один путь (авто-применение с debounce для тегов + кнопка для остальных), либо убрать эффект и оставить кнопку; в обоих случаях — индикатор «применяется…».

**V12.4. Админ-настройки: две формы с независимыми «Сохранить»**

`resources/js/pages/admin/settings/Index.svelte:103,171` — на одной странице две `<form>` (`form` — персональные настройки, `platformForm` — платформа), у каждой своя кнопка. Пользователь меняет чекбокс в первой, прокручивает, жмёт «Сохранить» у второй — правка теряется без предупреждения; нет ни dirty-индикатора, ни общей кнопки.

Там же: чекбоксы рендерятся нативным `<input type="checkbox">` (`:138,142,146,191`), хотя в проекте есть `Checkbox`-примитив и он используется в auth/админке — визуально и по клавиатуре поведение различается.

**Рекомендация (S):** одна форма с двумя секциями и одной кнопкой (или sticky-панель «Сохранить» с индикатором несохранённых изменений); заменить нативные чекбоксы на `Checkbox`.

**V12.5. Enum-значения в триггерах `Select` — без перевода**

`resources/js/pages/posts/PostUploadModal.svelte:96,111` и `resources/js/pages/admin/settings/Index.svelte:124` — в `SelectTrigger` показывается сырое значение (`safe`, `questionable`, `explicit`, `public`, `unlisted`, `private`, `sample`, `preview`, `original`). Для `rating`/`visibility` это допустимо (booru-термины), для размера превью — нет («sample» вместо «Образец»). Ключи в `lang` уже есть (см. `posts.rating`), но не используются в триггерах.

**Рекомендация (S):** маппинг значение → `$t('...')` в триггере (и в списке), по аналогии с `sort` в `posts/Index.svelte:293-297`.

---

**V12.6. Таблица тегов: подписи колонок и семантика**

`resources/js/pages/tags/Index.svelte:145-153`:

```svelte
<table class="w-full text-sm">
    <thead class="bg-muted/50 text-left">
        <tr>
            <th class="p-2 font-medium">{$t('common.tags')}</th>
            <th class="p-2 font-medium">{$t('common.tag_category.general')}</th>
```

- у `<th>` нет `scope="col"` — скринридер не связывает ячейки с заголовками;
- колонка «категория» подписана ключом `common.tag_category.general` («General»), а не «Категория»; та же ошибка в фильтре (`:108`) — пользователь видит «General» и не понимает, что это фильтр категорий;
- последняя колонка (действия) — пустой `<th>` без `sr-only`-подписи;
- заголовок «safe» (`:151`) — жёстко английский;
- для поиска используется нативный `<input>` (`:98-104`), хотя в проекте есть `Input`.

**Рекомендация (S):** добавить `scope="col"`, завести ключи `tags.category_column`/`tags.search`, `sr-only` для колонки действий, заменить инпут на `Input`.

**V12.7. Cookie `posts_quick` не доходит до сервера: быстрый фильтр не запоминается**

`resources/js/pages/posts/Index.svelte:52` пишет cookie из клиента:

```ts
document.cookie = `posts_quick=${period ?? 'fresh'}; Path=/; Max-Age=31536000; SameSite=Lax`;
```

а `app/Http/Controllers/PostController.php:332` читает её через `$request->cookie('posts_quick')`. Но в `bootstrap/app.php` включено шифрование cookie с исключениями только для `appearance`, `sidebar_state`, `color_scheme`:

```php
$middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'color_scheme']);
```

Клиентская cookie записана в открытом виде, `EncryptCookies` пытается её расшифровать, ловит `DecryptException` и подставляет `null` — сервер **никогда** не видит `posts_quick`. Поэтому «запомнить последний быстрый фильтр» (комментарий `PostController.php:323-327`) не работает: после перезагрузки лента открывается на «Свежем».

**Рекомендация (S):** добавить `posts_quick` в `except` (значение не конфиденциально) либо писать cookie через контроллер (`Cookie::queue`) и не полагаться на JS; заодно добавить тест на сохранение фильтра между запросами.

---

### V13. Дропдауны: пункты не закрывают меню, в колокольчике — вложенные `<button>`, Escape не работает

**1) Пункты меню не закрывают меню.** `resources/js/components/UserMenuContent.svelte:70` (и `:78, :97, :107, :149`, плюс `:164`):

```svelte
<Link class={props.class} href="/profile" prefetch onclick={props.onClick}>
```

`DropdownMenuItem.svelte:36` отдаёт сниппету ровно `{ class, onclick }` (в комментарии `:35` прямо предупреждают: «`onClick` Svelte 5 превратил бы в событие `Click`»). Значит `props.onClick` — всегда `undefined`, `setOpen(false)` не вызывается. Меню аккаунта (и `NotificationBell“, см. ниже) остаётся открытым поверх новой страницы; закрыть можно только кликом мимо. В «Модерации» (`AppSidebarHeader.svelte:152-160`) обработчик не прокинут вообще.

**2) Вложенная кнопка в колокольчике.** `resources/js/components/NotificationBell.svelte:59` — `<DropdownMenuTrigger>` **без `asChild`**; `DropdownMenuTrigger.svelte:26` в этом режиме рендерит собственный `<button>` и оборачивает переданный `<Button>` → невалидный `<button><button>`, два фокусируемых элемента на одну иконку, `aria-label` на внутреннем, обработчик на внешнем.

**3) Escape не закрывает кастомное меню.** `DropdownMenuContent.svelte:61-63`:

```svelte
role="menu"
tabindex="-1"
onkeydown={(event) => event.key === 'Escape' && close()}
```

Контейнер меню никогда не получает фокус (при открытии `focus()` не вызывается), поэтому `keydown` до него не доходит. Меню нельзя закрыть клавиатурой вовсе; пункты при этом не имеют `role="menuitem"`, у триггеров нет `aria-haspopup`/`aria-controls`.

**Рекомендация (M):** заменить `props.onClick` → `props.onclick` во всех пяти местах и прокинуть `onclick` в пункты «Модерации»; в колокольчике добавить `asChild` (как в `AppSidebarHeader.svelte:193`); в `DropdownMenuContent` переводить фокус на первый пункт при открытии и слушать Escape на `window`, либо заменить самописный `ui/dropdown-menu` на `bits-ui` (пакет уже в зависимостях).

---

### V14. Бейдж непрочитанных DMail не обновляется в реальном времени и не имеет «99+»

**Что видно:**

- `resources/js/stores/notifications.ts:13-24` — `dmailCount` (`writable`) и `resetDmailCount()`.
- `resources/js/layouts/AppLayout.svelte:101-123` — подписка на `DmailReceived` вызывает `pushDmail` (инкремент стора), а эффект инициализирует стор из `page.props.dmails.unread`.
- `resources/js/pages/dmails/Index.svelte:45-47` — тоже пишет в стор.
- **Но ни один шаблон его не читает:** `resources/js/components/AppSidebarHeader.svelte:106-108` и `UserMenuContent.svelte:38-40` считают число заново из `page.props`.

Следствие: пришло новое ЛС → тост есть, стор вырос, цифра на аватаре не изменилась до навигации/перезагрузки. Realtime-подписка в лейауте фактически не влияет на UI.

Плюс сам бейдж (`AppSidebarHeader.svelte:216-223`) выводит любое число (`min-w-4`, `text-[10px]`) — «1200» вылезает за круглую кнопку 36px, а `aria-label="Аккаунт"` (`:202`) перекрывает текст, так что скринридер о непрочитанных не узнаёт. Та же разметка скопирована в `UserMenuContent.svelte:81-87` и `NotificationBell.svelte:70-77`.

**Рекомендация (S):** читать стор как источник истины (`$derived($dmailCount)`) в шапке и меню; вынести `<UnreadBadge count>` с `count > 99 ? '99+' : count`, `aria-hidden` на пилюле и счётчиком в `aria-label` кнопки.

---

### V15. Мобильная панель сайдбара — не диалог, без Escape, focus trap и блокировки скролла

`resources/js/components/ui/sidebar/Sidebar.svelte:38-45`

```svelte
{#if $openMobile}
    <div class="fixed inset-0 z-50">
        <button class="fixed inset-0 bg-black/50" aria-label="Close" onclick={() => setOpenMobile(false)}>
```

Открытая панель — обычные `<div>`/`<button>`, без `role="dialog"`/`aria-modal`, без обработчика Escape и без `overflow: hidden` на `body`. Клавиатурный пользователь продолжает табать элементы под затемнением, страница под панелью скроллится пальцем, а подпись «Close» — английская.

**Рекомендация (M):** `role="dialog" aria-modal="true" aria-label={$t('common.navigation')}`, `<svelte:window onkeydown={... Escape ...}>` при `$openMobile`, фокус-трап и блокировка скролла; подпись — через `$t`.

---

### V16. Заметки: оверлей считается от контейнера, а редактор на видео получает URL видео

**1) Координаты.** `resources/js/pages/posts/Show.svelte:288` — контейнер `div.relative.mx-auto.max-w-4xl`, внутри `<img class="mx-auto ... max-h-[80vh] w-auto max-w-full object-contain">` (`:303-308`). `NoteOverlay.svelte:30` — `absolute inset-0`, проценты считаются от **контейнера**, а не от отрисованной картинки. Для портретного поста 2000×3000 в контейнере 896px картинка занимает ~480px по центру: заметка с `x=0.1` рисуется в 89.6px от контейнера вместо 208+48=256px — промах ~166px. Это касается всех типов заметок (прямоугольники, точки, полигоны).

**2) Редактор.** `Show.svelte:151` — `media = post.files.sample ?? post.files.original ?? post.preview_url`; для видео `sample` — это WebM/MP4, а `NoteEditor.svelte:111` рендерит `<img src={imageUrl}>`. На видео-постах вместо кадра — битая картинка, нарисовать заметку мышью нельзя; при отсутствии семпла в канвас грузится полноразмерный оригинал.

**Рекомендация (M):** обернуть медиа в `w-fit`-контейнер и положить оверлей в него (или считать `object-fit`-бокс через `naturalWidth/naturalHeight`); в редактор передавать `post.files.preview ?? post.preview_url` (для видео — постер), а `media` оставить плееру.

---

### V17. Навигация и сайдбар: `aria-current`, свёрнутый режим, английские подписи

1. **Активный пункт только цветом.** `AppSidebarHeader.svelte:122-130` — `whenCurrentUrl` подставляет классы, но нет `aria-current="page"`; то же в `layouts/settings/Layout.svelte:46-51`. Скринридер не сообщает, где пользователь.
2. **Свёрнутый сайдбар обрезает содержимое.** `Sidebar` — `collapsible="icon"` (`AppSidebar.svelte:43`), ширина 3rem, а `SidebarContent.svelte:11` даёт `group-data-[collapsible=icon]:overflow-hidden`; внутри остаются полноразмерные `SidebarSearch` (h-9) и строки тегов с тремя кнопками (`SidebarTags.svelte:225-231`). После сворачивания видны обрезанные края поля и торчащие «+/−».
3. **Английские строки в русском UI:** `SidebarTrigger.svelte:26` («Toggle sidebar»), `Sidebar.svelte:43` (`aria-label="Close"`), `ui/breadcrumb/Breadcrumb.svelte` (`aria-label="breadcrumb"`), `NavMain.svelte:24` («Platform»), `AppHeader.svelte:103` («Navigation menu»). Плюс `UploadZone.svelte:70` — `alt="preview"`.

**Рекомендация (S):** добавить `aria-current`; скрывать поиск/теги в icon-режиме (`group-data-[collapsible=icon]:hidden`); вынести подписи в `lang/*` и прогнать через `$t`.

---

### V18. Дизайн-токены `--destructive-foreground` и `--chart-*` не используются, а кнопки хардкодят `text-white`

`resources/js/components/ui/button/Button.svelte:28-29`, `badge/Badge.svelte:14-15`:

```svelte
destructive: 'bg-destructive text-white shadow hover:bg-destructive/90 dark:bg-destructive/60'
```

При этом `--destructive-foreground` объявлен в 16 местах `app.css` (по два на каждую из 8 схем), но **ни одним компонентом не читается** (grep по `resources/**` вне `app.css` — 0 совпадений); `--chart-1..5` — то же (используются только в `app.css`). В схемах, где `destructive-foreground` тёмный (dracula `#282a36`, catppuccin `#1e1e2e`, gruvbox `#282828`), `text-white` на светлом `destructive` даёт ~2.5:1 — токен «задумывался», но не подключён.

**Рекомендация (S):** заменить `text-white` на `text-destructive-foreground` в `Button`/`Badge`; `--chart-*` либо удалить, либо задокументировать как задел; добавить скрипт-проверку неиспользуемых токенов.

### V19. `Sheet`: `fixed relative` взаимоисключающи, а сам компонент — самописная модалка (сейчас в мёртвой ветке)

`resources/js/components/ui/sheet/SheetContent.svelte:60-65`

```svelte
class={cn(
    'fixed relative flex flex-col gap-4 overflow-y-auto border-none bg-background p-6 shadow-lg',
```

`cn()` = `twMerge(clsx(...))` — в группе `position` остаётся последняя утилита. Проверено фактически: `twMerge('fixed relative …')` → `relative …`. То есть панель рендерится как `relative`, а не `fixed`: `inset-y-0 right-0` её не сдвигает, шторка встаёт в левый верхний угол и перекрывается подложкой. Сейчас это **не влияет на пользователя**: `ui/sheet` импортируется только мёртвым `AppHeader.svelte:34` (см. V9); но если header-вариант вернут, мобильная шторка будет сломана. Сам `Sheet` при этом не использует bits-ui `Dialog`: нет `role="dialog"`/`aria-modal`, focus trap, Escape, блокировки скролла; подложка — `<button aria-label="Close">`, первый в порядке табуляции.

**Рекомендация (S/M):** удалить `Sheet` вместе с мёртвым `AppHeader` либо переписать на bits-ui `Dialog` (и убрать `relative` из базовой строки). Проверить `grep -n "fixed relative" resources/js` после правки.

### V20. CSP в dev блокирует шрифты Vite — интерфейс без фирменного шрифта

`resources/views/app.blade.php:10` подключает `@fonts`, и в dev шрифты `Instrument Sans` приходят с Vite-сервера (`http://localhost:5173/__laravel_vite_plugin__/fonts/…woff2`). CSP собирается из `config/security.php`:

```php
'font-src' => ["'self'", 'data:'],          // базовые директивы (строка 21)
'local' => [
    'script-src' => ['http://localhost:5173', "'unsafe-inline'"],
    'style-src' => ['http://localhost:5173'],
    'connect-src' => ['ws://localhost:5173', 'ws://localhost:8080', 'http://localhost:5173'],
],                                          // строки 30-34
```

Vite-источник добавлен в `script-src`/`style-src`/`connect-src`, но **не в `font-src`**. Живая проверка в браузере (Playwright, dev-стенд):

```
[console] Loading the font 'http://localhost:5173/__laravel_vite_plugin__/fonts/57809002f32f21ba.woff2'
violates the following Content Security Policy directive: "font-src 'self' data:". The action has been blocked.
```

На каждой странице — 3+ таких ошибки; браузер откатывается на системный шрифт, типографика dev-стенда не соответствует дизайну. В prod шрифты отдаются с `'self'` и грузятся.

**Рекомендация (S):** добавить `'font-src' => ['http://localhost:5173', "'self'", 'data:']` в `config/security.php` → `csp.local` (мерж уже поддерживает добавление источников к базовой директиве) и проверить страницу с открытой консолью.

---

## 5. Фронтенд-код

### F1. Локальные копии props не синхронизируются (потеря комментариев)

`resources/js/pages/posts/Show.svelte:142`

```ts
let liveComments = $state<CommentItem[]>(untrack(() => comments));
```

Список инициализируется один раз и дальше обновляется только WS-событиями (`:157-178`). После успешной отправки комментария форма делает Inertia-редирект, `comments` prop приходит новый — но `liveComments` остаётся старым. Если WS-событие не дошло (оно и не обязано доходить: `BROADCAST_CONNECTION=null` в тестах, обрыв сокета, другой воркер), комментарий не появится до перезагрузки. Тот же паттерн — в `posts/Index.svelte:48` (`tags` из `filters`) и `SidebarTags.svelte:76`, где синхронизация сделана через `$effect` — то есть подход в проекте уже есть, но применён непоследовательно.

**Рекомендация (S):** синхронизировать по факту смены prop (`$effect` + сравнение по `ulid`, как в `VoteWidget.svelte:34-49`), либо хранить только «дельту» WS-событий и рендерить `[...comments, ...liveAdded]`.

### F2. Оптимистичное избранное без отката

`resources/js/pages/posts/Show.svelte:210-215`

```ts
router[method](`/posts/${post.ulid}/favorite`, {}, { preserveScroll: true });
favorited = !favorited;
```

Нет `onError`-отката (в отличие от `VoteWidget`), нет блокировки повторного клика, нет `preserveState`. При 419/422/500 сердечко остаётся «нажатым» до перезагрузки.

**Рекомендация (S):** скопировать паттерн `VoteWidget` (сохранить `before`, откатить в `onError`, `pending` для блокировки).

### F3. Опрос `pending`-поста каждые 3 секунды без backoff

`resources/js/pages/posts/Show.svelte:196-206`

```ts
const timer = setInterval(() => { router.reload({ only: ['post'] }); }, 3000);
```

Если обработка зависла (упавший воркер/битый файл), вкладка бесконечно долбит сервер: каждые 3 с — полный запрос со всеми shared props (включая 42 КБ переводов) и `sidebarTags`. На мобильном это ещё и батарея.

**Рекомендация (S):** ограничить число попыток (например, 20), увеличивать интервал (3→10→30 с), останавливать при `document.hidden`, показывать «обработка занимает дольше обычного».

### F4. `t` — стор с неизменным значением: смена локали не реактивна

`resources/js/stores/locale.ts:50`

```ts
export const t = writable<Translator>(translate);
```

Значение стора — сама функция, она не меняется при смене `page.props.locale`/`translations`. Компоненты, у которых нет других зависимостей от props, не перерисуются после смены языка (сейчас спасает полная Inertia-навигация). Плюс `translate()` читает `page.props` в момент вызова — это скрытая связь с Inertia-страницей.

**Рекомендация (S):** сделать `$derived`-функцию от `page.props.translations` (Svelte 5-модуль `.svelte.ts`) либо обернуть в `writable` и обновлять `t.set(translate)` при изменении `translations` в `app.ts`/лейауте.

### F5. Дублирование: три реализации построения ссылок тегов

| Место | Что делает |
|---|---|
| `app/Http/Controllers/PostController.php:395-472` | `tagLink()` — only/include/exclude, rating/sort/period |
| `app/Http/Middleware/HandleInertiaRequests.php:150-182` | `tagLink()` — упрощённая копия (только href/selected) |
| `resources/js/components/SidebarTags.svelte:92-140` | `apply()` — ещё одна копия на клиенте |

Любое изменение формата фильтра (например, новый `rating=any` или порядок тегов) требует правки в трёх местах; уже сейчас серверная и клиентская версии расходятся по обработке `+`/`-`.

**Рекомендация (M):** один сервис `TagFilterUrl` (PHP) + один TS-хелпер, либо оставить только сервер (SidebarTags уже получает готовые `href`, клиентский `apply()` нужен лишь для оптимистичного отображения — его можно свести к `router.get(url)` с серверной ссылкой).

### F6. URL поста: `id` и `ulid` одновременно

`routes/web.php:58-63` принимает и числовой id, и ULID; при этом:

- `PostCardData` (`resources/js/types/post.ts:10-11`) говорит «числовой id — канонический адрес» и содержит оба поля;
- `PostGrid` по умолчанию строит `/posts/{id}` (`resources/js/components/posts/PostGrid.svelte:25`);
- мутации/правка/API используют `{post:ulid}`;
- `neighbors` собирает `/posts/{id}?...` (`PostController.php:181,185`).

Итог: у поста два валидных адреса, кэш/шаринг/аналитика расходятся, а разработчик каждый раз выбирает ключ «по памяти».

**Рекомендация (M):** оставить один канонический ключ (ULID — он и так используется в API и мутациях), числовой id редиректить 301 на ULID; в `PostCardData` убрать двусмысленность.

### F7. `any` и «мягкие» типы в примитивах

`resources/js/components/ui/button/Button.svelte:14-18,61`

```ts
type AsChildProps = { class?: string; onClick?: ...; [key: string]: any };
...
[key: string]: unknown;
```

`[key: string]: any` отключает проверку пропсов у всех кнопок (и маскирует опечатки в `variant`/`size`). Аналогично `DialogContent`/`Dialog` не прокидывают `...rest`, поэтому нельзя задать `aria-*` на контент.

**Рекомендация (S):** убрать `any`, использовать `HTMLButtonAttributes`/`HTMLAttributes<HTMLElement>` из `svelte/elements`; в `asChild`-ветке явно прокидывать `type`/`aria-*`.

### F8. Смешение Svelte 4-сторов и runes

`resources/js/components/ui/sidebar/SidebarProvider.svelte:3,33-46`

```ts
import { derived, readable, writable } from 'svelte/store';
const open = writable(initialOpen());
const isMobile = readable(false, (set) => { ... });
```

Внутри Svelte 5-проекта (везде runes) примитив остаётся на сторах. Это работает, но `$isMobile`/`$open` — автоподписки, а контекст `SidebarContext` типизирован сторами; смешение двух моделей реактивности затрудняет чтение и миграцию. `TagInput.svelte:264` использует `onDestroy` вместо `$effect`-cleanup — тот же класс.

**Рекомендация (S):** перевести на `$state`/`$derived` при следующей правке примитива (не срочно).

### F9. Каскадная отписка Echo гасит подписки других компонентов

`resources/js/composables/useEcho.ts:39-45`

```ts
return () => {
    if (kind === 'public') { echo.leaveChannel(channel); }
    else { echo.leave(channel); }
};
```

`echo.leave(name)` снимает канал целиком со всеми слушателями. На один и тот же `private-user.{id}` подписаны минимум три места: `AppLayout.svelte:108-114` (живёт всю сессию), `NotificationBell.svelte:49-51` и `pages/dmails/Index.svelte:55-59`. Сценарий: зайти в `/dmails` и вернуться → teardown страницы делает `leave(...)` → колокольчик и бейдж ЛС молча перестают получать события до перезагрузки. Это ровно тот класс бага, который в `docs/PROGRESS.md` описан как «Reverb иногда не работает».

**Рекомендация (M):** не вызывать `leave` на каждый компонент: держать счётчик подписок на канал (`Map<string, number>`) и уходить с канала только при нуле; либо в teardown делать `stopListening('.Event')`/`stopListening(name, handler)`.

### F10. Сетка, пагинация и теги — обычные `<a>`, а не Inertia `<Link>`

Inertia перехватывает только свой `<Link>`; глобального перехвата `<a>` нет. В проекте на обычных якорях висят основные переходы:

- `resources/js/components/posts/PostCard.svelte:89` — карточка поста;
- `resources/js/components/ui/pagination-links/PaginationLinks.svelte:36` — пагинация;
- `resources/js/components/tags/TagPill.svelte:42` — тег;
- `resources/js/pages/posts/Index.svelte:224-251` — быстрые фильтры (см. V12.2).

Следствие: каждый клик — полная загрузка документа (заново HTML+бандл, потеря Echo-подписок, нет progress-бара Inertia). В `posts/Index.svelte:2` `Link` импортирован, но не используется — задумка была.

**Рекомендация (M):** заменить на `<Link>` (для пагинации — с `preserveScroll`/`preserveState`), убрать неиспользуемый импорт.

### F11. «Применить» в ленте сбрасывает быстрый фильтр «за неделю/месяц»

`resources/js/pages/posts/Index.svelte:256-306` — GET-форма содержит только `tags`, `rating` (скрытое) и `sort` (скрытое). `filters.period` в форму не попадает, а Inertia-`Form method="get"` собирает query только из полей формы. На сервере запасное правило `PostController.php:335-337` срабатывает лишь при отсутствии `sort`, а форма присылает его всегда → cookie `posts_quick` игнорируется.

Сценарий: «Лучшее за неделю» (`?sort=score&period=week`) → ввести тег → «Применить» → топ за всё время, кнопка «Свежее» подсвечена активной. Фильтр теряется без сообщения.

**Рекомендация (S):** применять отбор через `router.get` с полным набором параметров (как в `clearTags`), либо добавить `<input type="hidden" name="period">` и поправить серверное условие.

### F12. `posts:return` пишется один раз — «Назад» теряет текущий отбор

`resources/js/pages/posts/Index.svelte:94-100`

```ts
$effect(() => {
    try { sessionStorage.setItem('posts:return', window.location.pathname + window.location.search); } catch { ... }
});
```

В эффекте нет ни одного реактивного чтения (`window.location` не реактивен), поэтому он выполняется один раз при монтировании. Фильтры меняются через `router.get(..., { preserveState: true })`, компонент не пересоздаётся → в storage остаётся старый `/posts`. Кнопка «Назад» на посте (`Show.svelte:218-241`) ведёт на ленту без отбора.

**Рекомендация (S):** читать `page.url` (`usePage()` уже есть) внутри эффекта — он реактивен.

### F13. `VoteWidget`: `pending` навсегда остаётся `true` при 403/429/500

`resources/js/components/posts/VoteWidget.svelte:63-73` — откат и сброс `pending` только в `onError`. Inertia вызывает `onError` лишь при наличии `errors` (422), а на HTTP-исключения и сетевой сбой — `onHttpException`/`onFinish`. Значит при 403 (политика), 429 (прокси) или 500 кнопки навсегда `disabled`, а счётчик показывает несуществующий голос. Дополнительно у `<span data-slot="vote-score">` нет `aria-live` — изменение счёта не озвучивается.

**Рекомендация (S):** сбрасывать в `onFinish`, откатывать в `onHttpException`, добавить `aria-live="polite"`.

### F14. `UploadZone`: Space скроллит страницу, drag мигает, лимит не проверяется, Blob течёт

`resources/js/components/posts/UploadZone.svelte`

- `:41-45` — `onkeydown` не делает `preventDefault()` для Space: при фокусе страница одновременно прокручивается.
- `:50` — `ondragleave={() => (dragging = false)}` всплывает от детей (превью), рамка мигает; нет счётчика `dragenter/dragleave`.
- `:4-7` — компонент не знает о лимитах (только `accept`/`onFile`), файл на 800 МБ принимается и падает 422 только после полной отправки.
- `:24` — `URL.createObjectURL`, освобождается только при следующем выборе (`:20-22`), но не при уничтожении → утечка Blob на каждое открытие модалки.
- `:38` — `role="button"` на контейнере, внутри которого `<video controls>`: вложенные интерактивные элементы (управление плеером конфликтует с кликом «выбрать файл»).

**Рекомендация (M):** `preventDefault` для Space; счётчик глубины drag; числовые лимиты в props и проверка в `choose()`; `$effect`-cleanup с `revokeObjectURL`; вынести превью из `role="button"`-контейнера.

### F15. Загрузка до 500 МБ без прогресса и без озвучивания ошибки

`resources/js/components/posts/PostUploadModal.svelte:39-42` — `useForm` отдаёт `form.progress`, но он нигде не читается (`EntityModal` умеет только `processing`). Лимит видео — 500 МБ (`config/media.php`), на медленном канале отправка идёт минуты без обратной связи. Ошибка файла выводится `<p class="text-destructive text-xs">` (`:73-75`) без `role="alert"` и связи с зоной.

**Рекомендация (M):** прогресс-бар (`role="progressbar"`, `aria-valuenow`) в футере модалки, `InputError` с `aria-describedby` на зоне.

### F16. «Табы» в `PostEditModal` без ARIA, ошибки сохранения/удаления не показываются

`resources/js/components/posts/PostEditModal.svelte:88-107` — переключатель «Основное/Теги» это две `<button>` без `role="tablist"`/`tab`/`aria-selected`/стрелок; активное состояние только цветом. Ни `submit()` (`:44-47`), ни `destroy()` (`:49-59`) не обрабатывают `onHttpException`/`onFinish`: при 403/419/500 пользователь не видит причины, а `confirmDelete` остаётся `true` — диалог подтверждения просто появляется снова.

**Рекомендация (M):** взять `@/components/ui/tabs` (bits-ui) или добавить роли вручную; обрабатывать ошибки и закрывать confirm в `onFinish`.

### F17. Чекбокс всегда отправляет скрытое поле: «Запомнить меня» не работает

`resources/js/components/ui/checkbox/Checkbox.svelte:45-47`

```svelte
{#if name}
    <input type="hidden" {name} {value} />
{/if}
```

Скрытый input рендерится **безусловно** и содержит статичный `value`, а не `checked`. `pages/auth/Login.svelte:81` использует `<Checkbox id="remember" name="remember" />`: в `FormData` уходит `remember=""` независимо от кликов, а Fortify читает `$request->boolean('remember')` → всегда `false`. Пользователь отмечает «Запомнить меня», но получает сессионную куку.

Второй дефект там же: `onclick={() => { if (!disabled) checked = !checked; }}` (`:36`) стоит **до** `{...rest}` (`:37`), поэтому любой переданный потребителем `onclick` полностью заменяет переключение (чекбокс перестаёт работать без ошибки типа). Плюс `rounded-lg` на боксе `size-4` (16px) превращает чекбокс в почти круг.

**Рекомендация (S):** рендерить hidden-input только при `checked` (`{#if name && checked}<input type="hidden" {name} value={value ?? '1'} />{/if}`) либо перейти на нативный `<input type="checkbox">`; объединить обработчики (`onclick={(e) => { userOnClick?.(e); if (!disabled) checked = !checked; }}`); `rounded-[4px]`.

### F18. Триггеры диалогов/меню теряют `class`, `disabled` и `data-test`

`resources/js/components/ui/dialog/DialogTrigger.svelte:5-11`, `dropdown-menu/DropdownMenuTrigger.svelte:13-16`, `sheet/SheetTrigger.svelte` — у компонентов нет ни `class`, ни `...rest`; в `{:else}`-ветке снипет получает пустой `{}`. Поэтому `<DialogTrigger class="…" data-test="…">` компилируется без ошибок, но атрибуты никуда не попадают; `disabled` на триггере не отключает открытие. E2E-селекторы `data-test="tag-colors-open"` (`tags/TagColorsDialog.svelte:27-33`) фактически висят на внутренней кнопке, а не на триггере.

**Рекомендация (S):** добавить `class?: string` + `...rest` и мержить их на примитив (в `asChild` — отдавать в снипет вместе с props bits-ui); либо требовать `asChild` везде, где нужны атрибуты.

---

## 6. Бэкенд-код

### B3. `PostController` — god object на 719 строк

`app/Http/Controllers/PostController.php` одновременно: экшен списка, экшен поста, соседи по поиску, сборка view-model сайдбара (`sidebarTags`, 100 строк), построение ссылок тегов (`tagLink`, 78 строк), парсинг тегов, связанные посты, abilities. Именно здесь сосредоточены 8 из 13 ошибок PHPStan (приложение A) — типы «плывут», потому что методы возвращают разнородные массивы.

**Рекомендация (M):**

1. Вынести `sidebarTags`/`tagLink` в `App\Services\Tags\SidebarTagsBuilder` (и переиспользовать в `HandleInertiaRequests` — закроет F5).
2. Вынести `neighbors`/`searchLabel` в `PostNeighborsService`.
3. Оставить в контроллере только `index/show/store/update/destroy/vote/flag`.

### B4. `store()`: проверка дубликата по md5 — TOCTOU при уникальном индексе

`app/Http/Controllers/PostController.php:280-286`

```php
$md5 = (string) md5_file((string) $file->getRealPath());
if (Post::query()->where('md5', $md5)->exists()) { throw ValidationException::withMessages([...]); }
$post = Post::query()->create([... 'md5' => $md5 ...]);
```

`posts.md5` — уникальный (`database/migrations/2026_11_14_130000_create_posts_table.php:23`). Два параллельных аплоада одного файла пройдут `exists()` и второй `create()` упадёт `UniqueConstraintViolationException` → 500 вместо понятного «файл уже загружен».

**Рекомендация (S):** обернуть `create` в `try/catch (UniqueConstraintViolationException)` и вернуть то же `ValidationException`, что и при `exists()` (как сделано в `VotePostAction.php:51-54` — там паттерн уже есть). Отдельно проверить мягко удалённые: `exists()` их не видит (`SoftDeletes`), но уникальный индекс `md5` они занимают — повторная загрузка ранее удалённого файла пройдёт проверку и упадёт 500; нужен `withTrashed()` (и решить, разрешать ли повторную загрузку).

### B5. `VotePostAction`: delete + create без транзакции

`app/Actions/Posts/VotePostAction.php:43-50`

```php
if ($existing !== null) {
    if ((int) $existing->score === $score) { throw ...; }
    $existing->delete();
}
try { return $post->votes()->create([...]); }
```

Если `create` упадёт (гонка/ошибка БД), старый голос уже удалён: пользователь теряет голос и `posts.score` уменьшается без компенсации.

**Рекомендация (S):** `DB::transaction(fn () => ...)` вокруг удаления и создания (observer внутри транзакции пересчитает score один раз).

### B6. Нет индексов под используемые сортировки

Индексы `posts` на сегодня: GIN по `tags_array`/`search_vector`, btree `(status, created_at DESC)`, `(user_id)`, `(parent_id)` (`database/migrations/2026_11_14_130000_create_posts_table.php:49-54`) и `(visibility, status)` (`2026_11_14_160000_add_visibility_to_posts_table.php:26`). Лента же умеет `sort=score` и `sort=favorites` (`PostController.php:627-633`), т.е. `ORDER BY score DESC, id DESC` / `favorites_count DESC, id DESC` — под эти сортировки индексов **нет**, и с `OFFSET`-пагинацией запрос будет сортировать всю подходящую выборку. Также нет композитного индекса, покрывающего типичный гостевой запрос «`visibility = public AND status = active AND rating = safe` + `ORDER BY created_at DESC`»: `(status, created_at DESC)` помогает, но `visibility`/`rating` фильтруются после.

**Рекомендация (M):** отдельной миграцией (поля схемы ТЗ не меняются, только индексы):

```sql
CREATE INDEX posts_score_index ON posts (score DESC, id DESC);
CREATE INDEX posts_favorites_index ON posts (favorites_count DESC, id DESC);
CREATE INDEX posts_visibility_status_created_index ON posts (visibility, status, created_at DESC);
```

Проверить `EXPLAIN (ANALYZE, BUFFERS)` на 100k+ строк (в проекте есть `tests/Feature/Performance`).

### B7. `HandleInertiaRequests::share()` — 4–5 запросов и 42 КБ JSON на каждый ответ

См. B2. Дополнительно: `currentUser()` (`:206-229`) выполняет `getAllPermissions()` и `getRoleNames()` (Spatie) на каждом запросе; `avatar` запрашивается `$user->profile()->value('avatar_path')` отдельным запросом (`:224-226`). Итого на каждую страницу — «фоновая» нагрузка, которая растёт с числом прав.

**Рекомендация (S):** кэшировать `permissions`/`roles` пользователя (Spatie cache уже есть — проверить, что TTL не 0), объединить `avatar` в eager-load `profile:id,user_id,avatar_path`, а `tagColors` — в `Cache::rememberForever` с инвалидацией из админки.

### B8. API: пять отдельных `Route::prefix('v1')` и нет пагинации комментариев

`routes/api.php:39,81,89,103,112,...` — группы `v1` открываются заново пять раз; читать файл тяжело, риск разъехавшихся middleware. Плюс `GET posts/{post}/comments` (`Api/V1/CommentController.php`) отдаёт все комментарии без `meta`/`links` — расходится с ADR-0009 (cursor-пагинация) и с `PostController` API, где пагинация есть.

**Рекомендация (S/M):** свести в один `Route::prefix('v1')->group()` с вложенными группами по middleware; добавить cursor-пагинацию комментариев.

### B9. Маршруты: две регистрации в строке и «поехавший» отступ

`routes/web.php:127`

```php
Route::get('tags/aliases', ...)->name('tags.aliases');    Route::post('tag-aliases', ...)->middleware('throttle:tag-alias')->name('tag-aliases.store');
```

`routes/web.php:253` — `Route::patch('dmails/...')` без отступа внутри группы. Pint проходит (не переформатирует), но глазами это ошибка; при следующей правке легко задеть не тот маршрут.

**Рекомендация (S):** разнести по строкам, выровнять; включить `.php`-форматтер для `routes/` (Pint уже включён — просто поправить вручную; Pint не переносит два statement'а на строку, т.к. это не стилевое нарушение).

### B10. `posts/{post}` принимает id и ULID — двойная канонизация

См. F6 (это одна проблема на два слоя): маршрут `routes/web.php:61-63` с regex `[0-9]+|ULID`, контроллер `PostController.php:94-99` ветвится `ctype_digit`, остальные маршруты — `{post:ulid}`.

**Рекомендация (M):** оставить ULID везде; числовой id — 301-редирект (SEO + консистентность).

### B11. Опрос `pending`-поста — см. F3

Отдельного backend-дефекта нет: teardown `clearInterval` в `Show.svelte` есть, проблема только в отсутствии backoff/лимита и в нагрузке на shared-props (F3, B2).

### B12. `HomeController` подмешивает приватное в публичные счётчики

См. V6: `hidden` считается по всем неактивным постам и отдаётся гостю. Плюс `HomeController` вызывает `PostController::index()` как сервис (`:35`) — контроллер-зависимость от контроллера; лучше вынести сборку ленты в сервис (пересекается с B3).

### B13. Аналитика просмотров постов не пишет subject (баг из красного теста)

`app/Http/Middleware/TrackPageView.php:34-38`

```php
if ($route === 'posts.show') {
    $post = $request->route()->parameter('post');
    $ulid = $post instanceof Model ? (string) $post->getAttribute('ulid') : null;
    $this->analytics->track('posts.viewed', ['post_ulid' => $ulid], $post instanceof Model ? $post : null);
}
```

Маршрут `posts/{post}` (`routes/web.php:61`) объявлен **без** implicit binding — параметр приходит строкой (id или ULID), поэтому `instanceof Model` всегда false: в `analytics_events` для `posts.viewed` нет ни `subject_id`, ни `post_ulid`. Метрика «просмотры постов» (ТЗ 8.2) нефункциональна; тест `AnalyticsTest:77` это ловит.

**Рекомендация (S):** резолвить пост явно: `Post::find($post)` / `Post::where('ulid', $post)->first()` (или вынести резолв в `PostController::show` и передавать модель через `$request->attributes`). После фикса — зелёный `AnalyticsTest`.

Живая проверка на Docker-стенде подтверждает: в `analytics_events` есть 10 событий `posts.viewed` (и `page.viewed`), но `posts.viewed.subject_id` — `NULL`; в контейнере тест падает так же, как на хосте.

### B14. N+1 по избранному в ресурсе поста

`app/Http/Resources/JsonApi/PostResource.php:56-68`

```php
if ($post->relationLoaded('favorites')) { return $post->favorites->contains('user_id', $user->id); }
return $post->favorites()->where('user_id', $user->id)->exists();
```

`PostController::index()` грузит только `with('user')` (`:642`), `relatedPosts()` — без `favorites`; при `PER_PAGE = 40` авторизованный пользователь получает до 40 дополнительных `exists()` на страницу ленты и до 12 на странице поста. Отдельный тест `LazyLoadingTest` покрывает не все маршруты, поэтому проблема не всплывает.

**Рекомендация (S):** грузить `favorites` ограниченно пользователем (`with(['favorites' => fn ($q) => $q->where('user_id', $authId)])`) или считать `withExists`-подзапросом в одном SQL; добавить ленту в `LazyLoadingTest`.

---

**6.1. HTTP/API: дополнительные дефекты**

### B15. API-токены обходят второй фактор

`app/Http/Controllers/Api/V1/AuthController.php:45-58` — `login()` проверяет бан, подтверждение e-mail и пароль, но **не проверяет 2FA**. `abilitiesFor()` (`:113-122`) лишь не выдаёт `admin`, если 2FA включён:

```php
$abilities = ['posts.read', 'posts.write', 'tags.write', 'notes.write', 'dmail'];
if ($user->hasAnyRole(['moderator', 'admin']) && ! $user->hasEnabledTwoFactorAuthentication()) { $abilities[] = 'admin'; }
```

При этом докблок класса (`:21-22`) утверждает паритет с веб-входом («активный бан, подтверждённый e-mail и включённый второй фактор»). Итог: у пользователя с включённой 2FA украденный пароль даёт токен, которым читаются личные сообщения (`ability:dmail`) и пишется контент. Пункт Д4 аудита 2026-11-23 про 2FA/бан/отзыв токенов закрыт лишь частично: бан и отзыв работают, второй фактор — нет.

**Рекомендация (M):** либо отдельный шаг `POST /api/v1/auth/two-factor-challenge` (одноразовый `login.id`-токен), либо, пока шага нет, выдавать 2FA-пользователям только `posts.read` и явно описать это в докблоке; в любом случае — не считать Д4 закрытым.

### B16. Комментарий через API создаётся без проверки видимости поста

`app/Http/Controllers/Api/V1/CommentController.php:49-56` — `store()` валидирует только `body` и сразу вызывает `StoreCommentAction`. В `index()` того же класса есть `Gate::authorize('view', $post)` (`:28`), в веб-`CommentController` — `#[Authorize('create', Comment::class)]`. Здесь ни `view`, ни `create`: зная ULID чужого `private`/`pending`-поста, можно оставить под ним комментарий, который уйдёт в broadcast и уведомление автору. В `Api\V1\NoteController::store:42` аналогичная проверка есть — то есть это пропуск, а не решение.

**Рекомендация (S):** добавить `Gate::authorize('view', $post)` и `Gate::authorize('create', Comment::class)` (лучше — внутрь `StoreCommentAction`, чтобы проверка не зависела от транспорта) и фича-тест на 404/403 для приватного поста.

### B17. N+1 по `post_files` на всех списках постов

`app/Support/Media/MediaUrl.php:92-107` — `versionedUrl()` при незагруженной связи делает `$post->files()->get()`. `PostResource.php:36-37` вызывает `MediaUrl::preview()` и `MediaUrl::sample()`, т.е. **два запроса на пост**. Запросы ленты не грузят `files` (`PostController.php:642` — только `with('user')`, `FavoriteController:32`, `TagController:79`, `ArtistController:58`, `PoolController::show:66`, `Api\V1\PostController::index` — вообще без `with`). На ленте из 40 постов — ~80 лишних запросов к `post_files`, плюс два на каждый пост на странице поста и на страницах тегов/пулов.

**Рекомендация (S):** добавить `->with('files')` во все выборки, отдающие `PostResource`, а в `MediaUrl` заменить `$post->files()->get()` на `$post->loadMissing('files')->files`; закрепить тестом запросов (`DB::listen`/`assertQueryCount`).

### B18. API v1 отвечает не по ADR-0009: плоские атрибуты и offset-пагинация у 5 из 6 списков

- `data` — результат `(new PostResource($post))->resolve()` (`Api\V1\PostController.php:58-65`, аналогично `TagController:35-43`, `PoolController:52-62`, `UserController:42-52`, `ForumController:36-46`, `ArtistController:42-52`), т.е. без `type`/`id`/`attributes`/`relationships`/`links` — при том, что `JsonApiResource::toDocument()` и `JsonApiCollection` реализованы и используются в `PostSearchController`/`TagAutocompleteController`.
- `GET /api/v1/posts` использует `cursorPaginate` (`:56`) — хорошо; а теги, пулы, пользователи, форум, артисты — `->paginate()` с `meta.current_page/last_page` (`TagController:32-40` и т.д.), хотя ADR-0009 п.3 запрещает page-number пагинацию в API v1.
- `docs/api-v1.md` при этом обещает cursor-пагинацию для `GET /api/v1/posts` (совпадает), но по остальным спискам формат не описан.

**Рекомендация (M):** либо привести все списки к `JsonApiCollection` + `cursorPaginate`, либо зафиксировать отклонение отдельным ADR и обновить `docs/api-v1.md` (сейчас один ресурс приходит в двух формах, клиенту нужен второй парсер).

**6.2. Домен, очереди, счётчики**

### B19. Перегенерация превью публикует скрытый/удалённый пост

`app/Jobs/ProcessUploadedPostJob.php:131-136`

```php
$post->update([
    'status' => Post::STATUS_ACTIVE,
    ...$this->restoredVisibility($post),
]);
```

`RegeneratePreviewsJob` переиспользует этот обработчик напрямую (`RegeneratePreviewsJob.php:94-101`), а он **всегда** ставит `active`. Ни `RegeneratePreviewsJob`, ни команда `media:regenerate-previews` не сохраняют/не восстанавливают прежний статус. Итог: `php artisan media:regenerate-previews <ulid>` для поста, скрытого автофлагом (`flagged`) или удалённого модератором (`deleted`), возвращает его в ленту и поиск — обход модерации без действия модератора, плюс уходит `PostStatusChanged`.

Там же: `$post->media()->...->delete()` выполняется до обработки и вне транзакции (`:63`) — при падении записи `media` для `original`/`frames` теряются безвозвратно.

**Рекомендация (S):** сохранять статус до вызова обработчика и восстанавливать после (или передавать флаг «не публиковать»), удаление `media` — после успешной обработки/в транзакции.

### B20. Один пользователь может автоскрыть пост тремя параллельными жалобами

`app/Actions/Moderation/FlagPostAction.php:26-36` — проверка «уже жаловался» и `create()` не атомарны, а в миграции `flagged_post_details` нет уникального индекса (`2026_11_14_130600_create_flagged_post_details_table.php:25` — только `index('is_resolved')`). `AutoFlagPostJob.php:49-58` считает **все** нерассмотренные жалобы и при `>= 3` (`config/moderation.php:12`) ставит `status = flagged`. Три параллельных запроса (двойной клик, скрипт, несколько вкладок) одного аккаунта закрывают пост; лимит `flag` 20/час этому не мешает.

**Рекомендация (S):** частичный уникальный индекс `unique(post_id, user_id) where is_resolved = false`, а в `AutoFlagPostJob` считать `distinct('user_id')` и исключать автора поста.

### B21. `database`-очередь: `retry_after` 90 с меньше таймаута видео-джобы 1800 с

`config/queue.php:43` — `'retry_after' => 90` для `database` (это дефолтное соединение: `.env` содержит `QUEUE_CONNECTION=database`), при этом у `ProcessUploadedVideoJob` `#[Timeout(1800)]` (`:33`), у Horizon-супервизора — `timeout => 1800`. Для `redis` автор осознанно поднял значение до 1860 с комментарием про дубли (`config/queue.php:71-74`), для `database` — нет, и `DB_QUEUE_RETRY_AFTER` отсутствует в `.env.example`.

Следствие: транскод дольше 90 с будет выдан второму воркеру; оба пишут `posts.md5`, `post_files` и коллекцию `original` — гонка и дубли артефактов.

**Рекомендация (S):** `DB_QUEUE_RETRY_AFTER` ≥ 1860 (или дефолт `redis`), зафиксировать инвариант «retry_after > timeout» тестом конфига.

### B22. Создание DMail пишет тред до проверок получателя

`app/Http/Controllers/DmailController.php:127-131` — `DmailThread::create()` выполняется до проверок «нельзя себе» (`:151`), «получатель не найден» (`:157`), «получатель отключил ЛС» (`:161`), каждая из которых делает `return back()->with('error', ...)`. Тред остаётся без единого письма; `Api\V1\DmailController::index:32-36` выбирает треды по `creator_id` → автор видит в API пустые «переписки», тогда как веб-список фильтрует `whereHas('dmails')`. Нет и `DB::transaction` вокруг «тред + письмо».

**Рекомендация (S):** сначала валидировать получателя, затем в транзакции создавать тред и письмо; в API использовать тот же критерий, что в вебе.

### B23. `post_count` пула расходится: increment без проверки, decrement без проверки

`app/Http/Controllers/PoolPostController.php:29-32`

```php
$pool->posts()->syncWithoutDetaching([$post->getKey() => ['sequence' => $next]]);
$pool->increment('post_count');
```

`syncWithoutDetaching` для уже добавленного поста — no-op, но `increment` выполняется всегда → счётчик растёт без нового поста. В `destroy()` (`:40-41`) — `detach()` + `decrement` без проверки, что пост был в пуле → счётчик уходит в минус. API-версия (`Api/V1/PoolPostController.php:36-43`) делает правильно (проверка `exists()` + `CountersService::recomputePools()`), и её докблок прямо предупреждает, что ручной инкремент давал расхождения.

**Рекомендация (S):** переиспользовать API-реализацию и/или пересчитывать счётчик в обсервере; `store`/`reorder` — в транзакции с `lockForUpdate`.

### B24. `statement_timeout` ставится на соединение и не снимается

`app/Support/Postgres/StatementTimeout.php:34-35` — `SET statement_timeout = …` (сессионная настройка PostgreSQL), сброса (`RESET`/`SET = 0`) нигде нет. Класс обещает «ставится перед поиском, обычные запросы не должны падать по таймауту», но на долгоживущих соединениях (Horizon, повторные запросы в одном процессе) лимит остаётся и применится к тяжёлым `UPDATE tags` в `CountersService`/массовых джобах.

**Рекомендация (S):** `try/finally` со сбросом, либо `SET LOCAL` внутри транзакции; регрессионный тест «после поиска лимит снят».

---

## 7. Тесты, CI, инструменты

### T3. CI-гейты: что реально проверяется

`.github/workflows/tests.yml` (в корне репозитория, не в `larabooru.develop/`) запускает: `composer install`, `migrate`, `npm ci && npm run build`, `svelte-check`, `tsc`, `pint --test`, `phpstan analyse`, `php artisan test --coverage --min=70`. Это хороший набор — **но**:

1. `phpstan` красный (T1), `php artisan test` красный (T7) **и** `pint --test` красный (T9) → job падает; `--coverage --min=70` при этом может «пройти», если считать по зелёным файлам, но шаг идёт после тестов и до него дело не доходит;
2. `.svelte` не форматируется и не проверяется (T2);
3. `app:check-translations` не запускается (T4);
4. E2E (`npm run e2e`) в CI не запускается вообще — 9 спек есть, но проверяются только вручную на Docker-стенде;
5. шаг `npm run build` собирает прод-ассеты, но **не** проверяет, что Wayfinder-маршруты в бандле относительные (см. историю в `docs/PROGRESS.md` — был инцидент с `forceRootUrl`).

**Рекомендация (M):** добавить в CI `app:check-translations`, `prettier --check`, и отдельный job `e2e` (поднять `docker compose`/`artisan serve` в CI или Playwright-контейнер) — хотя бы smoke-набор (логин, лента, пост, загрузка).

### T5. Тестовая база: результаты полного прогона

Полный `php artisan test` в рамках ревью: **5 failed, 7 skipped, 728 passed (3663 assertions), 520 с**. Разбор падений — T7 (два из них — реальные баги: аналитика и контракт события).

Структура набора хорошая: `Unit` — 7 тестов, `Feature` — 100+ файлов (Api 31, Media 17, Auth 15, Pages 12, Security 7, Posts 6, Tags 5, Models 5, Search 4, Seeders 4, …), E2E — 9 Playwright-спек; есть отдельные `tests/Feature/Quality`, `Security`, `Performance`, `Broadcast`, `Cache`, `Counters`.

Замечания по качеству набора:

1. **`tests/Unit/ExampleTest.php`** — «that true is true» из starter kit и `tests/Feature/ExampleTest.php` с ожиданием `Dashboard` на `/` — оба устарели (T7, падение №3).
2. `phpunit.xml` содержит большой пояснительный комментарий про `force="true"` и дублирующий блок `<server>` — решение правильное, но 17 переменных продублированы в двух блоках и легко разъедутся; страж `TestingEnvironmentTest` есть — хорошо.
3. `phpunit.xml` не задаёт `DB_HOST`/`DB_USERNAME` — локально тесты идут в БД из `.env`; при «чужом» `.env` прогон падает неочевидно (в этой сессии `larabooru_develop` отсутствовала, а тестовая БД — была).
4. E2E-спеки лежат в `tests/e2e`, а пустая папка `e2e/` в корне проекта — мусор (удалить).
5. 7 skipped — стоит проверить, что это осознанные `markTestSkipped` (например, без Imagick/Redis), а не «тихо выключенные» проверки: `php artisan test` не показывает причину в сводке.

### T6. `test-results/.last-run.json` и `reverb-test.log`

Оба в `.gitignore` (`larabooru.develop/.gitignore:52`, корневой `.gitignore:31`) — не проблема, просто артефакты локальных прогонов; можно не трогать.

### T9. Pint красный, а локальный `--parallel` даёт ложный зелёный

Полная проверка (без `--parallel`, как в CI `php vendor/bin/pint --test`):

```
FAIL   ........................................ 616 files, 12 style issues
⨯ app/Http/Controllers/PostController.php      class_attributes_separation, unary…
⨯ app/Http/Controllers/TagController.php       unary_operator_spaces, not_operator…
⨯ app/Http/Middleware/HandleInertiaRequests.php class_attributes_separation…
⨯ app/Jobs/ProcessUploadedPostJob.php          class_attributes_separation, unary…
⨯ app/Jobs/ProcessUploadedVideoJob.php         class_attributes_separation, unary…
⨯ app/Models/Post.php                          unary_operator_spaces, not_operator…
⨯ app/Models/Tag.php                           class_attributes_separation
⨯ app/Support/Media/MediaSettings.php          no_unused_imports
⨯ lang/en/home.php                             single_blank_line_at_eof
⨯ lang/ru/home.php                             single_blank_line_at_eof
⨯ routes/web.php                               no_multiple_statements_per_line, statement_indentation, ordered_imports
⨯ tests/Feature/Tags/SidebarTagsTest.php       fully_qualified_strict_types, ordered_imports
```

При этом на хосте `./vendor/bin/pint --test --parallel` вернул **exit 0** (и это же повторилось в первом прогоне в контейнере — там вывод был `FAIL`, но код возврата в PowerShell-обёртке терялся). То есть локальная проверка с `--parallel` на Windows **недостоверна**: параллельные воркеры Pint не отрабатывают, команда «успешна». CI запускает без `--parallel` → гейт красный.

**Рекомендация (S):** запускать локально `composer lint:check` (без `--parallel`) или починить parallel-режим; в CI оставить без `--parallel`; прогнать `pint` (fix) и закоммитить 12 файлов; добавить проверку `pint --test` в pre-push.

### T10. E2E-набор не проходит на текущем стеке и не запускается в CI

**Важно:** от `Dashboard` в проекте **осознанно отказались** — это подтверждено владельцем. Значит проблема не в редиректе, а в том, что тесты и часть кода всё ещё живут по старой модели; возвращать `/dashboard` не нужно.

- **Хелперы устарели:** `tests/e2e/support/actions.ts:87` и `:105` ждут после входа/регистрации URL `/dashboard`, а `config/fortify.php` задаёт `'home' => '/'` — живой вход (Playwright) приводит на `/`. Значит все спеки, использующие `login()`/`register()` (практически все 9), падают на первом же ассерте.
- **Хвосты Dashboard остались в коде и тестах:** маршрут `Route::inertia('dashboard', 'Dashboard')` (`routes/web.php:66`), страница `resources/js/pages/Dashboard.svelte`, мёртвый `AppHeader.svelte:46,63-64,150`, `tests/Feature/ExampleTest.php` (ждёт `Dashboard` на `/`), а также **6 фича-тестов**, использующих `/dashboard` как «просто авторизованную страницу»: `BannedUserTest`, `AdminPagesTest`, `ExternalAnalyticsTest`, `EmailVerificationConfigTest`, `LazyLoadingTest`, `AvatarTest` (см. S4).
- **Не в CI:** в `.github/workflows/tests.yml` шага `npm run e2e` нет; спеки проверяются только вручную.
- **Стенд медленный:** в dev-контейнере страница открывается 10–16 с (D6), поэтому 300-секундные таймауты `playwright.config.ts` маскируют проблему, а полный прогон занимает десятки минут.
- Живой браузерный smoke (вручную, вне Playwright-спеки) показал: страницы рендерятся, модалки открываются, real-time в dev доставляет `PostScoreChanged` — то есть UI в целом работоспособен, проблема в устаревших хелперах и отсутствии CI.

**Рекомендация (M):**

1. В `actions.ts` заменить ожидание `/dashboard` на `/` (и в `login()`, и в `register()`); проверить остальные `toHaveURL` в 9 спеках.
2. Удалить маршрут/страницу `Dashboard` и `ExampleTest`, перевести 6 фича-тестов с `/dashboard` на реальную авторизованную страницу (`/favorites` или `/posts?modal=create`; для `LazyLoadingTest`/`AvatarTest` проверить набор запросов) — **до** удаления маршрута, иначе они упадут.
3. Добавить job `e2e` в CI (Playwright-контейнер + `docker compose`), запускать хотя бы `posts-flow`/`entity-modals` как smoke.

---

## 8. Сквозные вопросы

### S1. i18n: один пропуск и «слепые зоны» проверки

- Паритет ключей идеальный: **604 vs 604**, `ru`-only/`en`-only = 0. Это сильная сторона.
- Пропуск: `posts.upload` (см. T4).
- `CheckTranslations` ищет только литеральные `$t('...')`/`translate('...')` (`app/Console/Commands/CheckTranslations.php:79`). Динамические ключи не проверяются: `$t(labelKey)` (`AppearanceTabs.svelte:39`, `UserMenuContent.svelte:135`), `$t(item.title)` (`Breadcrumbs.svelte:26,31`), `$t(favorited ? 'posts.unfavorite' : 'posts.favorite')` (`posts/Show.svelte:321`), `$t(\`common.tag_category.${tag.category}\`)` (`tags/Show.svelte`). Сейчас эти ключи существуют, но регрессия не будет поймана.
- Жёсткий английский в UI: `AppSidebar.svelte:32,37` («Repository», «Documentation»); в мёртвом `Dashboard.svelte` (`title="Dashboard"`, breadcrumb) — уйдёт вместе с S4.

**Рекомендация (M):** расширить парсер (разрешить `$t(...)` с аргументом-выражением и брать строковые литералы внутри; отдельный allowlist для динамических префиксов) и добавить в CI; вычистить хардкод.

### S2. Контракт props: расхождения между PHP и TS

`docs/props-contract.md` — источник истины. В коде видно несколько мест, где TS-типы описывают props «по памяти», а не по контракту:

- `resources/js/pages/posts/Show.svelte:34-105` — `interface Props` описан вручную (большой), при этом `PostDetailResource` — единственный источник; при добавлении поля в ресурс страница молча получит `undefined`.
- `resources/js/pages/posts/Index.svelte:17-40` — `filters.period` объявлен с ошибкой форматирования; `posts.links` типизированы вручную, хотя есть `PaginationProps`.

**Рекомендация (M):** генерировать TS-типы props из PHP-ресурсов (например, `spatie/laravel-typescript-transformer` или собственный артефакт в `resources/js/types/generated.ts`) и проверять в CI, что `Props` страниц ссылаются на сгенерированные типы. Как минимум — держать `docs/props-contract.md` и `interface Props` в одном PR (правило уже есть в `AGENTS.md`).

### S3. Дублирование форматтеров и «мелких» утилит

- `formatBytes` — только в `posts/Show.svelte:121` (ок), но аналогичная логика размера есть в `PostEditModal`/`PostUploadModal` (проверить при следующей правке).
- `new Date(...).toLocaleString()` продублирован в `CommentList.svelte:28-29` и `pages/forum/Show.svelte:133-134`; `relative-time.ts` — третий способ форматирования. Нет единого `lib/datetime.ts`.
- `formatDate`/`timeAgo` в разных страницах — стоит свести в один модуль и передавать локаль из `page.props.locale`.

### S4. Мёртвый код и «остатки» starter kit

**Dashboard отменён как раздел продукта** (подтверждено владельцем), но в коде остался целый пласт:

| Остаток | Где |
|---|---|
| Маршрут `dashboard` | `routes/web.php:66` — `Route::inertia('dashboard', 'Dashboard')->name('dashboard')` |
| Страница | `resources/js/pages/Dashboard.svelte` (заглушка starter kit, `PlaceholderPattern`) |
| Заголовок главной | `resources/js/pages/Home.svelte:29` — `AppHead title={$t('common.dashboard')}` → вкладка главной называется «Панель управления» (`lang/ru/common.php`) |
| Мёртвый компонент | `resources/js/components/AppHeader.svelte:46,63-64,150` (вместе с V9) |
| Тест | `tests/Feature/ExampleTest.php` — ждёт `component('Dashboard')` на `/` (падает, T7) |
| Фикстура тестов | `/dashboard` как «авторизованная страница» в `BannedUserTest`, `AdminPagesTest`, `ExternalAnalyticsTest`, `EmailVerificationConfigTest`, `LazyLoadingTest`, `AvatarTest` — после удаления маршрута упадут, перевести на `/favorites`/`/posts?modal=create` |
| E2E | `tests/e2e/support/actions.ts:87,105` — ожидание `/dashboard` (T10) |

Также в списке мёртвого: `tests/Unit/ExampleTest.php` («true is true») и пустая папка `e2e/` в корне проекта.

**Рекомендация (S/M):** удалить маршрут/страницу/`ExampleTest`, убрать Dashboard из мёртвого `AppHeader`, перевести фича-тесты и E2E-хелперы на реальные страницы, заменить `common.dashboard` в заголовке главной на `common.home`. Порядок: сначала тесты, потом удаление маршрута.

### S5. Документация vs код

- `PostController.php:49-51` утверждает «запись — заготовки Actions (`// TODO`, Фаза 6)», хотя Actions реализованы и TODO в `app/` нет (проверено поиском) — комментарий устарел и вводит в заблуждение.
- `docs/design/modals/SPEC.md:17` — «макет, реализация не начата», хотя модалки уже внедрены (и расходятся со спекой, V4). Стоит обновить статус спеки или пометить реализованные пункты.

---

## 9. Что сделано хорошо (не переделывать)

1. **Дисциплина комментариев «почему»** — почти каждое неочевидное решение объяснено (например, `PostController.php:288-291` про `unlisted` на время обработки, `SidebarTags` про гонку ссылок, `phpunit.xml` про `force="true"`). Это редкость и сильно помогает ревью.
2. **Медиа-безопасность** — `MediaController` канонизирует путь, отдаёт 404 для осиротевших файлов, проверяет `Gate::view` (app/Http/Controllers/MediaController.php:28-66); `MediaUrl` версионирует URL по размеру файла (`?v=`), чтобы `immutable`-кэш не показывал старую картинку.
3. **Паттерн optimistic UI с откатом** в `VoteWidget.svelte:34-49` — с защитой от «эха» props; это эталон, который стоит применить к избранному.
4. **Единая палитра/токены и схемы** (ADR-0022): 8 схем (default + 7 именованных), day/night, `data-theme` + `.dark`, без Tailwind-конфига — всё на CSS-переменных; легко расширять.
5. **Псевдо-локи и Actions**: тонкие контроллеры в 90% случаев, `#[Authorize]`-атрибуты, `VotePostAction` с защитой от гонки через `UniqueConstraintViolationException`, `ProcessUploaded*Job` с `Tries/MaxExceptions/Backoff`.
6. **Тестовая пирамида**: 146 файлов Pest, отдельные сьюты Security/Performance/Broadcast/Cache, `assertInertia` на страницах, 9 Playwright-спек (в т.ч. media, realtime, passkeys).
7. **i18n-инфраструктура**: 604 ключа, идеальный паритет ru/en, команда проверки, fallback на ключ.
8. **Fail-closed API-ability**: `EnsureApiAbility` при сессионной аутентификации отдаёт 403, а не «тихо проходит» (`app/Http/Middleware/EnsureApiAbility.php:44-49`) — закрывает известную особенность Sanctum `tokenCan()`.
9. **Заготовка JSON:API**: `JsonApiResource::toDocument()` + `JsonApiCollection` уже реализуют sparse fieldsets, `include` и дедупликацию `included` — привести к ADR-0009 остальные контроллеры дешевле, чем кажется (B18).
10. **Лимиты и счётчики централизованы**: rate limiter'ы собраны в `AppServiceProvider`, а `CountersService` считает денормализованные счётчики агрегатным SQL, а не в PHP.
11. **Docker-каркас продуман**: 8 сервисов с healthcheck (кроме vite), digest-пиннинг образов, ротация json-file логов (10 МБ × 3), loopback-порты, отдельный prod-контур с `name:` и общим томом `public`, non-root `www-data` в prod-образе, `config/route/view/events` кэши и отсутствие composer в рантайме, entrypoint с ожиданием БД и миграциями.

---

## 10. Приоритетный план

### Волна 0 — Docker и эксплуатация (1–2 дня)

| # | Задача | Файлы | Effort |
|---|---|---|---|
| D0-1 | Redis: в dev отключить `appendonly`, в prod — `stop_grace_period`, runbook `redis-check-aof` (D1) | `docker-compose*.yml`, `docs/deploy.md` | S |
| D0-2 | Сервис `scheduler` в dev и prod + разовый `recompute-all-counters` (D2) | `docker-compose*.yml` | S |
| D0-3 | Пересобрать prod-образ из HEAD, добавить версию/git sha в `/health` (D3) | `Dockerfile`, `HealthController` | S |
| D0-4 | Прокинуть `VITE_*` build-args (или runtime-конфиг) + CI-проверка бандла на `localhost`/`local-key` (D9) | `Dockerfile`, CI | M |
| D0-5 | `connect-src` для Reverb из env; `font-src` для Vite в dev (D10, V20) | `config/security.php` | S |
| D0-6 | Убрать `SESSION_SECURE_COOKIE=false`, заполнить Reverb-ключи в шаблоне, сверка `.env.production` с шаблоном (D11, D12) | `.env.production*`, CI | S |
| D0-7 | Dev-производительность: WSL/тома, `composer dump-autoload -o`, `opcache.validate_timestamps=0`, `xdebug.mode=develop`, `npm ci` один раз (D6, D8, D4) | `Dockerfile`, compose | M |
| D0-8 | `gzip`/brotli в nginx; обновить nginx/mailpit digest (D14, D15) | `docker/nginx/default.conf`, compose | S |
| D0-9 | Pint: прогнать fix по 12 файлам, локально запускать без `--parallel` (T9) | 12 файлов | S |
| D0-10 | E2E: ассерт `/` вместо `/dashboard`, job в CI (T10) | `tests/e2e/support/actions.ts`, CI | M |
| D0-11 | `user: www-data`/UID для app/horizon, права 775/664; `procps`; убрать `apt-get upgrade` и unpinned xdebug (D18, D17, D5) | `Dockerfile`, compose | M |

### Волна 1 — «зелёные гейты» (1–2 дня)

| # | Задача | Файлы | Effort |
|---|---|---|---|
| 1 | Починить красные тесты: аналитика (B13), контракт `CommentPosted`/ADR-0021, устаревшие `ExampleTest`/`HomeModesTest`/`PostTagStatsTest` | `TrackPageView.php`, `docs/adr/0021-*`, `tests/*` | M |
| 2 | Закрыть 2FA-дыру в API-токенах (B15) и проверку видимости при создании комментария (B16) | `Api/V1/AuthController.php`, `Api/V1/CommentController.php` | M |
| 3 | `tmpDir` в `phpstan.neon` + починить 13 ошибок | `phpstan.neon`, приложение A | M |
| 4 | Prettier + `prettier-plugin-svelte`, прогнать по 208 файлам, добавить в CI | `package.json`, `vite.config.ts`, `.github/workflows/tests.yml` | M |
| 5 | Добавить `posts.upload` в ru/en, включить `app:check-translations` в CI | `lang/*/posts.php`, CI | S |
| 6 | Починить 4 места со сбитым форматированием | `AppSidebarHeader.svelte:12`, `posts/Index.svelte:222`, `web.php:127,253` | S |

### Волна 2 — «то, что видит пользователь» (3–4 дня)

| # | Задача | Файлы | Effort |
|---|---|---|---|
| 7 | Мобильная навигация в панели сайдбара (V0) | `AppSidebar.svelte`, `lib/navigation.ts`, `NavMain.svelte` | M |
| 8 | Пункты меню закрывают дропдаун (`props.onclick`), `asChild` в колокольчике, Escape (V13) | `UserMenuContent.svelte`, `NotificationBell.svelte`, `DropdownMenuContent.svelte` | M |
| 9 | Бейдж ЛС: читать `dmailCount`, `99+`, `aria-label` (V14) | `AppSidebarHeader.svelte`, `UserMenuContent.svelte`, `NotificationBell.svelte` | S |
| 10 | Каскадная отписка Echo (F9) | `composables/useEcho.ts` | M |
| 11 | Заметки: координаты от картинки + превью вместо видео (V16) | `posts/Show.svelte`, `NoteOverlay.svelte`, `NoteEditor.svelte` | M |
| 12 | «Применить» не сбрасывает `period` (F11); cookie `posts_quick` в `except` (V12.7) | `posts/Index.svelte`, `PostController.php`, `bootstrap/app.php` | S |
| 13 | Чекбокс: «Запомнить меня» (F17) | `ui/checkbox/Checkbox.svelte`, `pages/auth/Login.svelte` | S |
| 14 | Сетка/пагинация/теги — через Inertia `<Link>` (F10, V12.2) | `PostCard`, `PaginationLinks`, `TagPill`, `Index.svelte` | M |
| 15 | skip-link + `id="main"` + landmarks шапки/футера (V1, V17) | `AppLayout`, `AppSidebarLayout`, `SidebarInset` | M |
| 16 | `h1` на `posts/Show`, `tags/Show`, auth-страницах | 9 страниц | S |
| 17 | `alt` главного медиа + осмысленный `<title>` поста | `posts/Show.svelte`, `PostCard.svelte` | S |
| 18 | Единый формат дат (`<time>`, Intl-локаль) | `lib/datetime.ts`, `CommentList`, `posts/Show`, `forum/Show` | S |
| 19 | Ссылки главной: «Пользователи»/«Скрытые» по правам | `Home.svelte`, `HomeController` | S |
| 20 | Откат оптимистичного избранного; `onFinish`/`onHttpException` в `VoteWidget` | `posts/Show.svelte`, `VoteWidget.svelte` | S |
| 21 | Ограничить опрос `pending` (лимит/backoff/`hidden`) | `posts/Show.svelte` | S |
| 22 | `UploadZone`: Space/drag/лимит/Blob; прогресс загрузки (F14, F15) | `UploadZone.svelte`, `PostUploadModal.svelte`, `EntityModal.svelte` | M |
| 23 | Триггеры: проброс `class`/`...rest` (F18) | `DialogTrigger`, `DropdownMenuTrigger`, `SheetTrigger` | S |

### Волна 3 — доступность и модалки (3–4 дня)

| # | Задача | Файлы | Effort |
|---|---|---|---|
| 24 | Контраст тем: `--ring`, `solarized`, `primary` в 4 схемах; скрипт-проверка | `app.css` | M |
| 25 | Подключить `--destructive-foreground` вместо `text-white` (V18) | `Button.svelte`, `Badge.svelte`, `app.css` | S |
| 26 | `EntityModal` по спеке: overlay/blur, радиус, паддинги, ✕ 44px, autofocus, `fieldset disabled`, фокус на ошибку | `EntityModal.svelte` + `docs/design/modals/SPEC.md` (статус) | M |
| 27 | `TagInput`: `aria-activedescendant`, option без кнопки, лимит без `disabled` | `TagInput.svelte` | M |
| 28 | Мобильная панель сайдбара как диалог (Escape/focus trap/scroll lock) (V15) | `ui/sidebar/Sidebar.svelte` | M |
| 29 | `aria-current` в навигации; скрыть поиск/теги в icon-режиме; английские подписи (V17) | `AppSidebarHeader`, `SidebarTags`, `SidebarTrigger`, `Breadcrumb` | S |
| 30 | Цвет тега: валидация контраста + CSS-переменная вместо inline `color` | `TagPill.svelte`, `TagCategoryColorController` | S |
| 31 | Табы `PostEditModal` на `ui/tabs` + обработка ошибок (F16) | `PostEditModal.svelte` | M |
| 32 | `prefers-reduced-motion` в базовом слое + `motion-reduce` у спиннера | `app.css`, `Spinner.svelte` | S |

### Волна 4 — производительность, домен и архитектура (1–2 недели)

| # | Задача | Файлы | Effort |
|---|---|---|---|
| 33 | Пагинация комментариев (веб + API), мемоизация `repliesOf` | `PostController:116`, `Api/V1/CommentController`, `CommentList` | M |
| 34 | Кэш переводов + `defer`/`optional` для `translations`, `tagColors`, `notifications` | `HandleInertiaRequests` | M |
| 35 | Eager load `files` во всех списках (B17) + `favorites` (B14) и тест на число запросов | `PostController`, `PostResource`, `MediaUrl` | M |
| 36 | Вынести `SidebarTagsBuilder`/`PostNeighborsService`, убрать 3 дубля `tagLink` | `PostController`, `HandleInertiaRequests`, `SidebarTags` | L |
| 37 | Индексы под сортировки + `EXPLAIN` на 100k | новая миграция | M |
| 38 | `ProcessUploadedPostJob` не публикует скрытый пост; `media` не удалять до успеха (B19) | `Jobs/ProcessUploadedPostJob`, `RegeneratePreviewsJob` | M |
| 39 | Уникальный индекс жалоб + `distinct user_id` в автофлаге (B20) | миграция, `FlagPostAction`, `AutoFlagPostJob` | S |
| 40 | `retry_after` > `timeout` для `database`-очереди (B21) | `config/queue.php`, `.env.example` | S |
| 41 | DMail: тред после валидации и в транзакции (B22); одинаковый список в вебе и API | `DmailController` | S |
| 42 | `post_count` пула через `CountersService` (B23) | `PoolPostController` | S |
| 43 | Сброс `statement_timeout` (B24) | `Support/Postgres/StatementTimeout.php` | S |
| 44 | API v1: единый JSON:API-формат и cursor-пагинация (B18) | `Api/V1/*`, `docs/api-v1.md` | L |
| 45 | Транзакция в `VotePostAction`, catch `UniqueConstraintViolationException` в `store()` | Actions/Controller | S |
| 46 | Канонический ULID-адрес поста (301 с id) | `routes/web.php`, `PostGrid`, `types/post.ts` | M |
| 47 | Удалить мёртвые компоненты (~20 КБ), `Sheet` и остатки Dashboard/starter kit: маршрут, страница, `ExampleTest`, 6 фича-тестов на `/dashboard`, E2E-хелперы (V9, V19, S4, T10) | `routes/web.php`, `pages/Dashboard.svelte`, `tests/*` | M |
| 48 | Сгенерировать TS-типы props из ресурсов | `resources/js/types`, `docs/props-contract.md` | L |

---

## 11. Ревью на Docker-стенде

Стенд поднят из `docker-compose.yml` (dev, `:8000`) и `docker-compose.prod.yml` (`:8001`), проверен в браузере (Playwright/Chromium), через HTTP и внутри контейнеров. Код проекта не менялся; в окружении пришлось починить два тома Redis (см. D1) — это восстановительная операция, не правка проекта.

### 11.1. Запуск стека и инфраструктура

**D1 (P0). Стек не поднимается после жёсткого завершения: повреждён AOF Redis.**

Первый `docker compose up -d`:

```
redis  Restarting (1) Less than a second ago
ERROR: dependency failed to start: container laraboorudevelop-redis-1 is unhealthy
```

Лог Redis:

```
# Bad file format reading the append only file appendonly.aof.10.incr.aof:
  make a backup of your AOF file, then use ./redis-check-aof --fix <filename.manifest>
```

Тома: dev — `appendonly.aof.10.incr.aof` 65 626 112 байт (битых 2 595), prod — 61 239 296 (битых 1 143). Причина — остановка Docker Desktop во время записи AOF; Redis с `appendonly yes` не стартует и уходит в бесконечный рестарт, а зависимые сервисы (app/nginx/horizon/reverb) не запускаются либо работают без Redis (ошибки `getaddrinfo for redis failed` в логах Reverb/Horizon).

Лечение, которое пришлось применить вручную:

```bash
docker run --rm -i -v laraboorudevelop_redis-data:/data redis:7 \
  sh -c "printf 'y\n' | redis-check-aof --fix /data/appendonlydir/appendonly.aof.manifest"
# то же для larabooru-prod_redis-data
```

**Рекомендация (S/M):**

1. В dev отключить `appendonly` (сессии/кэш/очередь эфемерны) — тогда порча AOF невозможна; при необходимости персистентности — `--appendonly no --save 900 1`.
2. Для prod: `stop_grace_period` (≥30 с), `appendfsync everysec`, документированная процедура `redis-check-aof` в `docs/deploy.md`; healthcheck уже есть, но он не спасает от цикла.
3. Добавить в runbook раздел «Redis Restarting → AOF corrupted» с командой выше и предупреждением: после `docker desktop stop` сначала `docker compose stop`, потом закрывать Desktop.

**D2 (P1). В стеке нет планировщика: ночные задачи никогда не выполняются.**

`php artisan schedule:list` внутри контейнера перечисляет 4 задачи:

```
0 4 * * *  recompute-all-counters
0 3 * * *  aggregate-daily-analytics
30 4 * * * prune-analytics-events
0 * * * *  php artisan media:prune-temporary
```

Но ни в одном compose нет сервиса `scheduler`/`schedule:work`/cron (`grep -i schedule docker-compose*.yml` — 0 совпадений), и в контейнерах `app`/`horizon` нет процесса планировщика (`docker top` — только php-fpm и horizon:supervisor/worker).

Живое следствие: в dev-БД 25 постов, 16 активных публичных, 75 файлов, а **у всех 14 тегов `post_count = 0` и `safe_post_count = 0`** (API `/api/v1/tags` и сайдбар показывают нули). Данные засеяны, но `recompute-all-counters` не запускался ни разу. Аналогично не чистятся `tmp/`-медиа и не агрегируется аналитика.

**Рекомендация (S):** добавить сервис:

```yaml
scheduler:
    <<: *app-service           # prod
    command: php artisan schedule:work
    depends_on: { postgres: { condition: service_healthy }, redis: { condition: service_healthy } }
```

и аналогичный в dev (или `cron` в контейнере `app`). Плюс healthcheck «последний запуск < 2 мин» и тест, что `schedule:list` не пуст.

**D3 (P0 для prod-контура). Запущен стейл-образ: prod отдаёт не текущий код.**

- контейнер `larabooru-prod-app-1` работает из образа `sha256:db2485f2…` (`larabooru-prod:local`), формально созданного **2026-11-26 13:13 MSK**;
- но живой `:8001` на `/` отдаёт **`h1 "Добро пожаловать"` и `<title>Dashboard - Larabooru`**, т.е. стартовый `Dashboard`, которого в текущем коде на `/` нет (там `Home`/`posts/Index`);
- в собранном бандле — `key: 'moebooru-local-key'`, которого нет ни в текущем `.env.example`, ни в `.env.production`;
- HEAD `7141f31` от 2026-11-28 21:03, rename-коммит `f2e4da2` — 2026-11-26 12:10 (в нём `.env.example` уже содержал `larabooru-local-key`).

То есть содержимое образа не соответствует ни текущему HEAD, ни состоянию репозитория после rename: вероятно, образ собран из старого рабочего дерева или собран с агрессивным кэшем слоёв. Формальная дата сборки здесь не показатель — проверять надо содержимое.

**Рекомендация (S):** пересобрать `--no-cache` (или `--pull --no-cache`) из текущего HEAD, задеплоить по digest из GHCR; добавить в `/health` и `about` версию (`APP_VERSION`/git sha) и вывести её в подвале админки, чтобы стейл-образ было видно сразу; в CI публиковать образ только из тега/коммита.

**D4 (P2). `vite` без healthcheck, `npm ci` на каждом старте.**

`vite` — единственный сервис без `healthcheck`; команда `npm ci && npm run dev` выполняется при каждом `up` (1–2+ минуты на bind mount), при этом контейнер уже «Up». `app` healthcheck проверяет только TCP 9000, а не HTTP/`/up`.

**Рекомендация (S):** healthcheck для `vite` (`wget -q -O- http://127.0.0.1:5173/@vite/client`), `npm ci` — в Dockerfile/entrypoint с кэшем, а не в `command`.

**D5 (P2). В образе нет `ps`/procps.** `docker compose exec app ps aux` → `sh: ps: not found`; диагностика процессов внутри контейнера невозможна без `docker top`. Добавить `procps` в dev-стадию.

### 11.2. Производительность dev-стека (Windows + bind mount)

**D6 (P0 для DX). Dev-стенд практически неработоспособен: 5–17 секунд на страницу.**

| Метрика | Значение |
|---|---|
| `php artisan --version` в контейнере | **17.1 с** (с Xdebug) / **16.1 с** (без) |
| `require vendor/autoload.php` | 1.3 с |
| Регистрация провайдеров | +5.3 с |
| Boot провайдеров | +4.8 с |
| `stat` файла на bind mount | **2.49 мс** (против 0.002 мс на FS контейнера) |
| Чтение файла на bind mount | **5.9 мс** (против ~0) |
| Обход `vendor/laravel` (2 697 файлов) | **6.4 с** |
| HTTP `/health` | 6.8 с |
| HTTP `/login`, `/posts` | 7.9–16 с |
| Браузер `domcontentloaded` | 10.6–16 с |
| Полный Pest-прогон | **1488 с (24 м 48 с)** против 520 с на хосте |

Причина — не Xdebug (с ним и без разница ~1 с), а тысячи `stat`/`read` по bind mount `.:/var/www/html` в Docker Desktop на Windows: Composer-автолоадер не оптимизирован, Laravel читает десятки config/lang файлов, `opcache.validate_timestamps=On` проверяет mtime на каждом запросе. Xdebug при этом включён всегда (`xdebug.mode=develop,debug,coverage` — coverage не нужен вне тестов).

**Рекомендация (M):**

1. Держать проект в WSL2-ФС (или использовать named volume для `vendor`, `node_modules`, `bootstrap/cache`, `storage/framework`).
2. В dev-образе: `composer dump-autoload -o`; `opcache.validate_timestamps=0` (+ `opcache.revalidate_freq=0`) и перезапуск FPM при правке PHP; `xdebug.mode=develop` без `coverage`, а лучше `XDEBUG_MODE=off` по умолчанию (`XDEBUG_MODE=debug` при отладке).
3. Проверить после правок: `/login` < 1 с, `php artisan --version` < 1 с.

**D7 (P1). Тесты в контейнере в 2.9 раза медленнее.** 1488 с против 520 с — те же причины; `--coverage --min=70` в CI добавит ещё. E2E с таймаутами 300 с на такой стенд не годится (T10).

**D8 (P1). Сборка фронта: 2 м 3 с, из них Wayfinder 84 с; в образе та же сборка — 15 с.**

```
[PLUGIN_TIMINGS] @laravel/vite-plugin-wayfinder buildStart 84.3s (68%)
@tailwindcss/vite:generate:build 20.4s (17%)
vite-plugin-svelte:compile 7.8s
✓ built in 2m 3s
```

`docker build --target assets` (контекст в образе, без bind mount) собрал те же ассеты за **15 с**. Вывод: генерацию Wayfinder и сборку делать в CI/образе, а не на bind mount; либо хотя бы кэшировать `vendor`/`node_modules` в томах.

### 11.3. Production-контур

**D9 (P0). Клиентский Reverb-конфиг запекается в бандл из `.env.example`, а не из `.env.production`.**

Стадия `assets` (`Dockerfile:128-133`) копирует `.env.example` → `.env` и запускает `npm run build`; `.dockerignore` исключает `.env.production`, поэтому Vite (mode=production) видит только значения из `.env.example`. Результат свежей сборки:

```
broadcaster:`reverb`, key:`larabooru-local-key`, wsHost:`localhost`, wsPort:8080, wssPort:8080,
forceTLS:false
```

А сервер в prod-контуре использует `REVERB_APP_KEY=prod-local…`, `REVERB_HOST=reverb`, `REVERB_PORT=8080`. Браузер в проде подключится к `ws://localhost:8080` с dev-ключом → real-time не работает ни при каком домене. В старом образе — та же ошибка плюс ключ `moebooru-local-key` (D3).

Обратная сторона: сборка **в dev-контейнере** (bind mount) видит лежащий на хосте `.env.production` — после `docker compose exec vite npm run build` в `public/build` оказывается `key:'prod-local-key', wsHost:'localhost', wsPort:443, forceTLS:true`. То есть один и тот же `npm run build` в образе и в dev-контейнере даёт два разных, оба неверных для своего окружения бандла.

**Рекомендация (M):**

1. Прокинуть build-args в стадию `assets`:
   ```dockerfile
   ARG VITE_REVERB_APP_KEY
   ARG VITE_REVERB_HOST
   ARG VITE_REVERB_PORT
   ARG VITE_REVERB_SCHEME
   ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY ...
   ```
   и собирать `docker build --build-arg ...` из CI/compose (`build.args` из `.env.production`).
2. Либо перейти на runtime-конфиг: `<meta name="reverb-key" ...>` / `window.__REVERB__` в `app.blade.php`, а `lib/echo.ts` читает его — тогда один образ годится для всех окружений.
3. Добавить CI-проверку: в prod-бандле не должно быть `localhost`, `larabooru-local-key`, `moebooru`.

**D10 (P0 в локальном prod-контуре). CSP `connect-src 'self'` блокирует WebSocket Reverb.**

`config/security.php:22` — `'connect-src' => ["'self'"]`, а Reverb живёт на отдельном origin/порту. Живой браузер на `:8001`:

```
Connecting to 'ws://localhost:8080/app/larabooru-local-key?...' violates the following
Content Security Policy directive: "connect-src 'self'"
Connecting to 'wss://localhost:8080/app/larabooru-local-key?...' violates ... "connect-src 'self'"
```

Итог: real-time в prod-контуре невозможен даже при правильном ключе; в консоли две ошибки, WS не устанавливается.

**Рекомендация (S):** добавлять origin Reverb в `connect-src` из конфига:

```php
'connect-src' => array_values(array_filter([
    "'self'",
    env('REVERB_PUBLIC_ORIGIN'), // wss://example.com или wss://example.com:443
])),
```

и проверять в браузере после деплоя (`page.on('websocket')`).

**D11 (P1). `.env.production` отключает `Secure` у сессионной куки.**

Шаблон `.env.production.example` содержит `SESSION_SECURE_COOKIE=true`, а локальный `.env.production` — `false`. Живые ответы `:8001`: `larabooru-session=...; httponly; samesite=lax` — **без `Secure`**. Это ровно класс проблемы Д6 из аудита 2026-11-23, но в prod-файле.

**Рекомендация (S):** убрать явный `false` (дефолт `config/session.php:176` уже включает `Secure` при `APP_ENV=production`), добавить в деплой-чеклист сверку `.env.production` с шаблоном.

**D12 (P2). В шаблоне prod пустые ключи Reverb.** `.env.production.example`: `REVERB_APP_ID=` и `REVERB_APP_KEY=` пусты; при копировании «как есть» сервер Reverb завершается сразу (известная проблема из `docs/PROGRESS.md`). Добавить инструкцию генерации (`openssl rand -hex 16`) и валидацию на старте entrypoint.

**D13 (P2). Абсолютные URL ассетов ломают страницу при другом хосте.** HTML содержит `http://localhost:8001/build/assets/...` (APP_URL). При открытии по `http://127.0.0.1:8001` CSP `'self'` считает это другим origin и **блокирует CSS/JS**: страница без стилей, консоль полна ошибок (проверено). Для реального домена это значит «работает только через ровно тот host, что в APP_URL».

**Рекомендация (S):** относительные ассеты (`ASSET_URL` пустой, Vite `base: '/'`), либо явно документировать требование; в nginx добавить редирект `127.0.0.1` → `localhost`/домен.

**D14 (P2). Нет gzip/brotli.** `GET /build/assets/app-*.js` → `Content-Length: 208728`, **без `Content-Encoding`**. Включить `gzip on; gzip_types text/css application/javascript image/svg+xml application/json; gzip_vary on;` (или brotli) — экономия ~3× на JS.

**D15 (P2). Устаревшие sidecar-образы.** `nginx:1.27-alpine` — 19 месяцев (mainline 1.27 снят с поддержки), `axllent/mailpit:v1.21` — 23 месяца. Обновить digest; Trivy в CI сканирует только app-образ.

**D16 (P2). `docker-compose.prod.yml`:** `horizon`/`reverb` зависят от `app: condition: service_started` (не `service_healthy`) — могут стартовать до миграций entrypoint; нет `stop_grace_period` у horizon (рестарт убьёт джобу), нет TLS-блока (закомментирован), нет backup-сервиса/крона (Фаза 12).

### 11.4. Dockerfile и права

**D17 (P2). Воспроизводимость сборки.** В `Dockerfile`:

- `apt-get -y upgrade` в `base` (строка 66) — при pinned digest всё равно тянет свежие пакеты, образ меняется со временем;
- dev: `pecl install xdebug` без версии (строка 89) и `curl -fsSL https://deb.nodesource.com/setup_22.x | bash -` (строка 97) — против принципа «все версии пиннуются» из комментария в `base`;
- `.dockerignore:12-13` утверждает «Сборка фронтенда делается ДО сборки образа», хотя есть стадия `assets` — комментарий устарел.

**D18 (P2). Root и права.** `docker compose exec app id` → `uid=0(root)`; `storage`, `bootstrap/cache`, `storage/framework/views` — `drwxrwxrwx` (0777); media-файлы — `root:root 0644`, php-fpm — `www-data`. Любая artisan-команда из `exec` создаёт root-файлы, которые fpm не сможет перезаписать/удалить; обход — только `umask 022` у horizon. Рекомендация: `user: "${UID:-1000}:${GID:-1000}"` (или `www-data`) для app/horizon, `chown -R www-data:www-data storage bootstrap/cache`, права `775/664`.

### 11.5. Живые проверки UI, API, real-time

**D19 (P1/P2). Что подтвердилось в браузере.**

| Проверка | Результат |
|---|---|
| Страницы `/`, `/posts`, `/tags`, `/forum`, `/pools`, `/login`, `/register` | 200, рендерятся, заголовки/`h1` на месте |
| `/dashboard`, `/admin/users` для гостя | 302 на логин (ок) |
| `/health` | `{"status":"ok"}` (database/redis/disk/queue ok) |
| Публичный пост `/posts/{ulid}` и `/posts/{id}` | **оба 200** — дубликат URL подтверждён (F6) |
| Приватный пост гостем: страница | **403** (ADR-0020 требует 404) — известный открытый пункт |
| Приватный пост: API `show` / `comments` | 404 / **403** — несогласованно, `comments` раскрывает существование |
| `/media/...` публичного поста | 200, `immutable, max-age=31536000, public` (ок) |
| `/media/...` приватного поста | 404 (ок) |
| API `/api/v1/posts` | 200, JSON:API-обёртки нет (B18), cursor-meta есть |
| API `/api/v1/tags` | 200, `post_count=0` у всех (D2) |
| CORS preflight | `Access-Control-Allow-Origin: http://localhost:8000` (ок для dev) |
| Меню аккаунта: клик «Профиль» | URL остаётся `/`, меню не закрывается — V13 подтверждён |
| Мобильный 390px | видимых ссылок навигации в шапке — **0**; в панели сайдбара — только логотип — V0 подтверждён |
| Dev real-time | WS `ws://localhost:8080`, подписка `post.{ulid}`; `TestEvent` и `PostScoreChanged` доставлены — **канал работает** |
| Prod real-time | WS заблокирован CSP (D10), ключ в бандле не тот (D9) |
| CSP dev | шрифты Vite заблокированы (V20) |
| Консоль dev | JS-ошибок нет, только CSP-ошибки шрифтов |

Плюс при загрузке страницы поста Echo подписывается на канал **дважды** (в кадрах: `pusher:unsubscribe` → `pusher:subscribe` снова): `$effect` в `Show.svelte:153-192` перезапускается (зависимость от `post.ulid`, при этом внутри колбэка читается `liveComments`). Двойная подписка не ломает доставку, но даёт лишние кадры/запросы; стоит вынести подписку в эффект с `untrack`/ключом по `ulid`.

### 11.6. Сводка Docker-находок

| ID | Приоритет | Кратко | Effort |
|---|---|---|---|
| D1 | P0 | Redis AOF → цикл рестартов, стек не поднимается | S/M |
| D2 | P1 | Нет планировщика: 4 задачи не выполняются, счётчики нулевые | S |
| D3 | P0 (prod) | Стейл-образ: `/` = Dashboard, ключ moebooru (не текущий HEAD) | S |
| D4 | P2 | `vite` без healthcheck, `npm ci` на каждый старт | S |
| D5 | P2 | В образе нет `ps` | S |
| D6 | P0 (DX) | Dev-стенд 5–17 с/страница, boot 16 с (bind mount) | M |
| D7 | P1 | Тесты 24 м 48 с в контейнере | — |
| D8 | P1 | Сборка 2 м, Wayfinder 84 с; в образе 15 с | S |
| D9 | P0 (prod) | `VITE_*` запекаются из `.env.example`, prod-ключ не тот | M |
| D10 | P0 (prod) | CSP `connect-src 'self'` блокирует WS Reverb | S |
| D11 | P1 | `SESSION_SECURE_COOKIE=false` в `.env.production` | S |
| D12 | P2 | Пустые Reverb-ключи в prod-шаблоне | S |
| D13 | P2 | Абсолютные URL ассетов + CSP ломают доступ по другому хосту | S |
| D14 | P2 | Нет gzip/brotli | S |
| D15 | P2 | Устаревшие nginx/mailpit образы | S |
| D16 | P2 | `depends_on: service_started`, нет stop_grace/TLS/backup | S/M |
| D17 | P2 | Воспроизводимость: `apt-get upgrade`, unpinned xdebug, установка Node через curl-pipe-bash | S |
| D18 | P2 | Root в exec, 0777 на storage, root-owned media | S |
| D19 | P1/P2 | Live: 403 вместо 404, дубликат URL, меню/мобильная навигация, двойная подписка | S/M |

---

## Приложение A. 13 ошибок PHPStan (level 7)

Получены с изолированным `tmpDir` (см. T1); на чистом кэше воспроизводятся.

```
app/Http/Controllers/PostController.php:332  Cannot cast array|string|null to string.
app/Http/Controllers/PostController.php:504  sidebarTags(): параметры $filters/$selectedTags без типа в iterable.
app/Http/Controllers/PostController.php:537  tagLink(): параметр #2 $selected ожидает list<string>, передан array.
app/Http/Controllers/PostController.php:544  excludedTagNames(): параметр #1 ожидает list<string>, передан array.
app/Http/Controllers/PostController.php:562  tagLink(): параметр #2 $selected ожидает list<string>, передан array.
app/Http/Controllers/PostController.php:598  tagLink(): параметр #2 $selected ожидает list<string>, передан array.
app/Http/Controllers/PostController.php:603  sidebarTags(): возвращаемый тип не совпадает с фактическим.
app/Http/Middleware/HandleInertiaRequests.php:111  sidebarTagsGlobal(): тип возврата не совпадает.
app/Http/Middleware/HandleInertiaRequests.php:127  notifications(): тип возврата не совпадает.
app/Http/Resources/JsonApi/CommentResource.php:49  Cannot call method toIso8601String() on string.
app/Http/Resources/JsonApi/DmailResource.php:32   Cannot call method toIso8601String() on string.
app/Support/Media/MediaUrl.php:100              Strict comparison string === null всегда false.
```

**Как читать:**

- `PostController:332` — реальная проблема: `(string) $request->cookie(...)` на массиве даст `"Array"` и warning; cookie лучше валидировать.
- `CommentResource:49`/`DmailResource:32` — вероятно, ложные срабатывания larastan (в моделях `edited_at => datetime`), но их нужно либо задокументировать, либо привести к явному `?->toIso8601String()` с `@phpstan-ignore` и комментарием.
- `MediaUrl:100` — мёртвая ветка: `PostFile->path` объявлен строкой; проверку `=== null` убрать, оставить `=== ''`.
- Остальные 8 — следствие «массивов без формы» в `PostController`/`HandleInertiaRequests` (закрывается B3 + аннотации `list<...>`/`array{...}`).

## Приложение B. Команды для повторной проверки

```powershell
cd "D:\Work folder\Orphen\AI Projects\larabooru\larabooru.develop"

# 1. PHPStan с изолированным кэшем (обходит общий %TEMP%\phpstan)
#    ВАЖНО: писать конфиг БЕЗ BOM, иначе PHPStan скажет "Found section '﻿includes'".
$root = (Get-Location).Path
$cfg  = Join-Path $env:TEMP 'larabooru-phpstan.neon'
$content = @"
includes:
    - $root\vendor\larastan\larastan\extension.neon
    - $root\vendor\nesbot\carbon\extension.neon
parameters:
    paths:
        - $root\app
        - $root\bootstrap\app.php
        - $root\config
        - $root\database
        - $root\routes
    tmpDir: $env:TEMP\larabooru-phpstan-cache
    level: 7
"@
[System.IO.File]::WriteAllText($cfg, $content, (New-Object System.Text.UTF8Encoding($false)))
php vendor\phpstan\phpstan\phpstan analyse -c $cfg --no-progress

# 2. Остальные гейты
npx svelte-check --tsconfig ./tsconfig.json
npx tsc --noEmit
npx vp check
php vendor/bin/pint --test            # БЕЗ --parallel: на Windows --parallel даёт ложный exit 0
php artisan app:check-translations
php artisan test

# 3. Доказательство, что .svelte не форматируется
npx vp fmt --check resources/js/components/AppSidebarHeader.svelte   # → "Expected at least one target file"

# 4. Контраст тем (скрипт из V5)

# 5. Docker-стенд (Linux, ближе к CI)
docker compose up -d
docker compose ps --format 'table {{.Service}}\t{{.Status}}'
docker compose exec -T app php artisan test                     # 5 failed / 735 passed, ~25 мин
docker compose exec -T app vendor/bin/pint --test
docker compose exec -T app php artisan app:check-translations
docker compose exec -T vite npm run build                       # ~2 мин, Wayfinder ~84 с
docker compose exec -T app php artisan schedule:list            # 4 задачи — но планировщика в compose нет
docker compose exec -T postgres psql -U larabooru -d larabooru_develop -tAc \
  "select count(*) from tags where post_count > 0"              # 0 — счётчики не пересчитаны
docker compose logs --tail 50 app nginx horizon reverb

# 5.1 Redis не стартует после жёсткого завершения (D1)
docker run --rm -i -v laraboorudevelop_redis-data:/data redis:7 \
  sh -c "printf 'y\n' | redis-check-aof --fix /data/appendonlydir/appendonly.aof.manifest"
docker compose up -d redis

# 5.2 Живой браузер (Playwright из node_modules, скрипт вне проекта)
#  node node_modules/.cache/<script>.mjs   — см. методику §Приложение C
```

## Приложение C. Методика и ограничения

**Что делалось:** чтение кода (каркас, все ключевые страницы, `PostController`, `HandleInertiaRequests`, API-слой, миграции, тесты, CI), запуск линтеров/тестов/PHPStan/проверки переводов, расчёт контраста тем, проверка паритета ru/en и размера payload, поиск мёртвого кода и дублирования.

Дополнительно по страницам и каркасу работал параллельный проход (11 зон: каркас, посты, теги/артисты/пулы, форум/ЛС/профиль, настройки/админка/auth, UI-кит и CSS, frontend-lib, HTTP-слой, домен, БД/тесты/CI, сквозные вопросы). В отчёт вошли только те находки, которые удалось подтвердить по коду повторно; формулировки «как в игре» и предположения без доказательств отброшены.

Отдельно перепроверены наиболее серьёзные находки второго прохода: `fixed relative` в `SheetContent` (подтверждено `twMerge` через `node`), отсутствие проверки 2FA в `Api\V1\AuthController` (код прочитан), N+1 по `post_files` (цепочка `PostResource → MediaUrl → files()`), `posts_quick` и `EncryptCookies` (список `except` в `bootstrap/app.php`), «Запомнить меня» (`Checkbox` + hidden input), автофлаг по жалобам (`FlagPostAction` + миграция без unique), `retry_after` (`config/queue.php`), `statement_timeout` (нет сброса). Находки, которые не удалось подтвердить или которые дублировали уже известное, в отчёт не включены.

**Docker-этап (раздел 11).** Подняты оба контура (`docker compose up -d`, `docker-compose.prod.yml`); починены тома Redis (AOF); в dev-БД применены миграции. Внутри контейнеров запущены: `php artisan test` (полный, 25 мин), `pint --test`, `app:check-translations`, `npm run build`, `schedule:list`, `migrate:status`, `about`, `horizon:status`, `queue:monitor`; собрана стадия `assets` из чистого контекста (`docker build --target assets`) и исследован её бандл. Через HTTP проверены статусы 16 маршрутов, заголовки безопасности/CSP/cookies, gzip, CORS, media (public/private), API (posts/tags). В Chromium (Playwright) проверены: логин, рендер страниц, модалки, меню аккаунта, мобильный вьюпорт 390px, CSP-ошибки, WebSocket-кадры Echo (подписка и доставка `TestEvent`/`PostScoreChanged`). В БД проверены счётчики тегов, приватные посты, очередь/failed jobs. Файловая производительность измерена микробенчмарками (stat/read/обход каталогов) внутри контейнера.

**Что не проверялось:**

1. Живой UI проверялся точечно: Docker-стенд поднят, страницы открыты в Chromium (Playwright), снят мобильный скриншот, проверены меню, CSP, real-time. Но **не пройдены все 43 страницы и все состояния** (пустые/ошибочные/загрузка), поэтому часть пунктов V11 и страничные мелочи V10 остаются по разметке. Пункт «меню остаётся открытым» (V13) подтверждён вживую; «каскад `echo.leave`» (F9) — только кодом.
2. Полный прогон E2E (`npm run e2e`) не завершён: хелперы ждут `/dashboard`, а Dashboard отменён и логин ведёт на `/` (T10), плюс dev-стенд медленный. Вместо него — ручные Playwright-сценарии (логин, модалки, меню, мобильный вид, real-time).
3. Безопасность: аудит `CODE_REVIEW_2026-11-23.md` не дублируется; два пункта, которых там не было (B15 — 2FA для API-токенов, B16 — создание комментария без проверки видимости), включены в раздел 6. Полный security-аудит этим отчётом не заменяется.
4. Производительность под нагрузкой (k6) — не запускалась; выводы B6/B2/D6 сделаны по коду и замерам (включая файловые бенчмарки в контейнере).
5. Юридические/лицензионные аспекты (Imagine/FFmpeg, шрифты Bunny) — вне рамок.
6. Тесты: 7 skipped на хосте в контейнере выполняются (0 skipped) — расхождение окружений; причины скипов на Windows не разбирались.
7. Docker-образы не сканировались на CVE (`docker scout`/Trivy локально недоступны); в CI Trivy проверяет только prod-образ приложения, но не sidecar-образы (D15).

**Состояние окружения после ревью:**

- dev-стек (`:8000`) и prod-контур (`:8001`) запущены; для запуска пришлось починить AOF Redis в обоих томах (D1) — файлы `appendonly.aof.10.incr.aof` обрезаны `redis-check-aof`.
- В dev-БД применены 8 pending-миграций (`php artisan migrate --force`), т.к. dev-стек не мигрирует автоматически.
- `public/build` пересобран внутри `vite`-контейнера (dev-значения `VITE_*`, см. D9).
- Код проекта не изменялся; создан только этот отчёт.

**Допущения:**

- Оценки трудозатрат — для Senior-разработчика, знакомого с проектом.
- Приоритеты — с точки зрения «сначала зелёные гейты и работоспособный стенд, затем то, что видит пользователь, затем архитектура».
- D6 (скорость dev) измерена на Windows + Docker Desktop; на Linux/WSL2-ФС цифры будут другими, но bind mount остаётся главным фактором.
