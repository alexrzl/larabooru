# Волна 12 — баннер очереди модерации на главной

> Запрос владельца 2026-12-04: в бэклоге `TODO.md` («Низкий приоритет») висел
> пункт «Очередь модерации: баннер для стаффа» — «N постов ожидают проверки» на
> главной. Решение принято вместе с волной 11 в тот же вечер.
>
> Источник истины по состоянию — `docs/PROGRESS.md`; бэклог — `TODO.md`.

## 1. Решения владельца (2026-12-04)

- Считаем `pending` + `flagged`; `deleted` не входит (он остаётся в `counters.hidden`).
- Показываем только при `total > 0` — «пустая» плашка не нужна.
- Только режим `home_mode=counter`. В режиме `latest` главная отдаёт `Posts/Index`
  с другим контрактом props — отдельная задача, если понадобится.
- Текст без склонений: в проекте нет plural-форм (`|{…}` в `lang/`, `trans_choice`
  не используется, `$t()` их не умеет), поэтому «Очередь модерации: N».
- Вся плашка — ссылка на `/admin/flagged` (маршрут `admin.flagged.index`).

## 2. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **12.1** | Проп `queue: {pending, flagged, total} \| null` — считается и отдаётся только стаффу (`moderation.view.queue`), остальным `null` | `app/Http/Controllers/HomeController.php` | Pest `HomeCountersTest` |
| **12.2** | Блок `[data-slot="home-queue-banner"]` над формой поиска: `min-h-11`, `motion-reduce`, `aria-label` с расшифровкой ссылки, шеврон `aria-hidden` | `resources/js/pages/Home.svelte`, `lang/{ru,en}/home.php` | svelte-check/tsc/Prettier |
| **12.3** | Контракт props: новый раздел `#### Home` в §10.3 (до волны 12 главная в контракте не была описана) | `docs/props-contract.md` | сверка с `Home.svelte` |
| **12.4** | Второй `COUNT` каждой группы — без `group by`: две простые выборки читаются проще и совпадают по стилю с `counters` | — | — |

## 3. Инварианты

- Проп `queue` — `null` у гостя и у пользователя без `moderation.view.queue`;
  число не утекает в HTML до проверки права (считается только для стаффа).
- `queue.total = pending + flagged`; `counters.hidden` не менялся.
- Контракт props изменён в одном PR вместе с `interface Props` в `Home.svelte`
  и `assertInertia`-тестами (`HomeCountersTest`), как требует `docs/props-contract.md` §10.5.
- Тач-цель баннера ≥ 44 px (`min-h-11`), переходы гасятся `motion-reduce`.

## 4. Приёмка

- Pest: `HomeCountersTest` (стафф видит числа, гость/юзер — `null`);
- PHPStan L7 — 0, Pint, `app:check-translations`;
- svelte-check 0/0, tsc 0, Prettier, `vp check`, `npm run build`.
