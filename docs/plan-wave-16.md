# Волна 16 — сводка дашборда 2.0

> Запрос владельца 2026-12-05: следующая волна — «Сводка дашборда 2.0»
> (вариант рекомендован и выбран владельцем).
>
> Что расширяем: `/dashboard` уже даёт счётчики постов/комментариев/пользователей/
> флагов и размер очереди, но без динамики и без разбивки по очередям. Добавляем
> график активности за период и панель очередей; заодно закрываем пункт
> «Превью видео: авто-постер» — он уже реализован в `ProcessUploadedVideoJob`
> (проверяем и помечаем).
>
> Источник истины по состоянию — `docs/PROGRESS.md`; бэклог — `TODO.md`.

## 1. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **16.0** | Этот план + решения владельца | `docs/plan-wave-16.md` | решения зафиксированы до кода |
| **16.1** | Бэкенд: `config/dashboard.php` (дни графика, список очередей), `DashboardController` — серия активности из агрегатов, размеры очередей, `failed_jobs`, `job_tasks`, `can.view_horizon` | `config/dashboard.php` (новый), `.env.example`, `app/Http/Controllers/DashboardController.php` | один `group by` по агрегатам, никаких N+1; `Queue::size()` не валит страницу |
| **16.2** | UI: SVG-график активности (без зависимостей), панель очередей с разбивкой, `failed_jobs`/`job_tasks`, ссылка на Horizon только админу; переводы ru/en | `resources/js/pages/Dashboard.svelte`, `lang/{ru,en}/dashboard.php` | 375/1280 без горизонтального скролла, `role="img"`+`aria-label`, пустое состояние |
| **16.3** | Контракт §10.4 + тесты дашборда; проверка и закрытие «авто-постер видео» | `docs/props-contract.md`, `TODO.md`, `tests/Feature/Pages/DashboardTest.php` (новый) | `assertInertia` на все новые props; TODO закрыт с обоснованием |
| **16.4** | Гейты, Pro-ревью, коммит, push, стенд | — | Pest полный, PHPStan L7 = 0, Pint, переводы, svelte-check, tsc, Prettier, `vp check`, build |

## 2. Инварианты

**Активность.**

- Источник — `analytics_daily_aggregates` с `dimension = ''` и метриками
  `posts.uploaded`, `posts.viewed`, `comments.posted`, `users.registered`: это
  те же агрегаты, что читает `/admin/analytics`, второго расчёта по дням не
  заводим. Просмотры — четвёртая линия: без них дашборд показывал «нет данных»
  там, где агрегаты есть (найдено на стенде 2026-12-05: посты/комментарии/
  регистрации нулевые, просмотры 11 и 85).
- Период — `dashboard.activity_days` (по умолчанию 14, кламп 1..90); серия
  **дополняется нулями** на каждый день периода, чтобы график не «прыгал» на
  пропущенных днях.
- Нет агрегатов (аналитика ещё не собрана) — честный пустой вид с подсказкой,
  а не линия из нулей без объяснения.

**Очереди и задачи.**

- Имена очередей — `config/dashboard.php` (отражение `onQueue()` из
  `app/Jobs/*`: `default`, `images`, `video`, `analytics`, `notifications`,
  `moderation`); размеры — `Queue::size($name)`, любая ошибка драйвера →
  `null` для этой очереди (страница не падает, показываем «н/д»).
- `failed_jobs` — число из таблицы Laravel (источник для Horizon/`queue:failed`);
  `job_tasks` — счётчики `pending`/`failed` по константам модели.
- Ничего не кэшируем: цифры должны быть живыми на момент открытия страницы.
- **Horizon — только ссылка**: `Gate::allows('viewHorizon')` (сейчас роль
  `admin`), метрики Horizon по Redis не читаем (это зона разработчика).

**Контракт props (изменение).**

- `stats.queue` заменяется структурой `queues` (общий размер остаётся в
  `queues.total`); `stats` больше не содержит размера очереди.
- Новые props: `activity {days, from, to, series[]}`, `queues {items[], total,
  failed, tasks {pending, failed}}`, `can.view_horizon`.
- Правка `Dashboard.svelte` (`interface Props`) + `docs/props-contract.md`
  §10.4 + `assertInertia` в `DashboardTest` — в одном коммите (AGENTS 6).

## 3. Что осознанно вне объёма

- Метрики Horizon (Redis: latency/throughput) — только ссылка на `/horizon`.
- Настройка периода на самой странице (кнопки 7/14/30): период задаётся
  конфигом, страница — обзорная, глубокий разбор — `/admin/analytics`.
- Real-time обновление цифр (WebSocket): страница обновляется при открытии.
- Изменения `/admin/analytics` и его props.

## 4. Приёмка

- Pest полный, PHPStan L7 — 0, Pint, `app:check-translations`;
- svelte-check 0/0, tsc 0, Prettier, `vp check`, `npm run build`;
- Pro-ревью дельты до коммита; затем коммит, push, выкладка стенда.

## 5. Pro-ревью 2026-12-05

**Вердикт: были блокеры → исправлено** (`deepseek-account/deepseek-v4-pro`, high).
Ревью поймало то, что не увидели гейты по отдельности: полный прогон падал на
старом тесте, который утверждал удалённый prop.

Внесено:

- `blocker` — `tests/Feature/DashboardTest.php:53` всё ещё проверял
  `stats.queue` (без него полный Pest: 6 failed). Тест обновлён:
  `missing('stats.queue')` + `hasAll(['activity', 'queues', 'can'])`; его
  покрытие цифр (spam/flags) сохранено, файл не удалён.
- `low` — `config/dashboard.php` объявлял `horizon_url`, но никто его не читал
  (в UI жёстко `/horizon`): мёртвый ключ удалён.
- `low` — не был покрыт `null`-путь очередей (сбой драйвера): добавлен тест с
  `Queue::shouldReceive('size')->andThrow(...)` → `items.N.size = null`,
  `total = null`.
- `nit` — неточность про `sync`: `SyncQueue::size()` возвращает `0`, а `null`
  бывает только при исключении; комментарии контроллера и контракта уточнены.
- `nit` — комментарий к списку очередей: `notifications` заведена не через
  `onQueue()` джобов, а в `config/horizon.php`; формулировка исправлена.
- `nit` — `queueUnknown` в UI сделан `$derived`, как остальные метки.

Проверено и признано корректным: чтение агрегатов одним запросом (те же метрики
и `dimension = ''`, что у `/admin/analytics`), кламп дней и нулевое заполнение,
`total` — сумма только известных размеров, `failed_jobs`/`job_tasks` и их
константы, гейт `viewHorizon` (только admin; гость/юзер отсекаются раньше),
`$derived`-графики без деления на ноль, Tailwind-классы линий не выпадают из
сборки, контракт §10.4 соответствует коду.
