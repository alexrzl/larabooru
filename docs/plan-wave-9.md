# Волна 9 — полоса пула и родственных постов на странице поста

> Согласовано 2026-12-02 (владелец): гибрид «A на десктопе, свёрнутая строка на
> мобильном», чипы пулов, окно ±12, скрытие помнится навсегда.
> **Статус:** 9.1–9.4 закрыты 2026-12-02 (Pest 849 passed, PHPStan 0, Pint 648,
> e2e `pool-rail` 1 passed, `responsive` 4/4; браузер 1280/375 зелёный).
> Шаблоны и правила — `docs/design/pools/SPEC.md` (мокапы: `variant-a.png`,
> `variant-b.png`, `mobile.png`; реализация — `implemented-*.png`).

## 0. Роли

| Роль | Инструмент | Задачи |
|---|---|---|
| **Lead** | корневой агент (Flash) | сервер, компоненты, тесты, гейты, коммиты |
| **Pro** | `subagent(deepseek-account/deepseek-v4-pro)` | ревью каждого батча до коммита |
| **Локальная** | `local_worker` | read-only git/логи, если понадобится |
| **Владелец** | — | правки по виду, выкладка на стенд |

Правила: один батч — один коммит; никто из детей не пушит; push/deploy — Lead по
команде владельца.

## 1. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **9.1** ✅ `d431402` | **Данные и контракт props.** Сервис строит: выбранный пул (окно ±12, `position`/`total` по видимым, `prev`/`next`), список пулов поста для чипов, родство (`parent`, `children[]`, `siblings_count`). Выбор пула: `?pool={ulid}`, если он среди доступных, иначе первый. Видимость — те же правила, что у ленты: `visibleTo($user)->guestSafe($user)->active()`; приватные пулы — по `Gate::view`. | `app/Services/Posts/PostRailService.php` (новый), `app/Http/Controllers/PostController.php` (`show()` — eager-load и props), `tests/Feature/Posts/PostRailTest.php` | Pest: props для поста в пуле (позиция/окно/соседи), гость не видит скрытых постов пула и скрытых детей, `?pool=` приоритет, пост без пула/родства → `null`, число запросов на страницу ≤ N (тест по `DB::listen`); PHPStan L7 |
| **9.2** ✅ `9aad1ef` | **Компонент полосы.** `PostPoolRail.svelte`: desk — двухрядная полоса (пул + родственные), mobile — свёрнутая строка 44 px с раскрытием; чипы пулов; лента миниатюр с обведённой текущей; ‹ ›; «Открыть пул»; «×» → `localStorage` `post_rail_hidden_v1`; пункт «Показать полосу» в меню поста. Ключи переводов ru/en. | `resources/js/components/posts/PostPoolRail.svelte` (+ `RailThumb.svelte` при необходимости), `resources/js/lib/rail-hidden.ts`, `lang/{ru,en}/posts.php` | svelte-check 0/0, tsc 0, Prettier, `vp check`, build; клавиатура (Tab/Enter), `aria-current="page"`, `aria-expanded`; после reload скрытие помнится |
| **9.3** ✅ `52f91d8` | **Интеграция на страницу.** Полоса между шапкой поста и медиа; ссылки миниатюр с `?pool=`; центрирование текущей (`scrollIntoView({inline:'center'})`); `data-slot="post-rail"`; обновление `docs/props-contract.md` и `interface Props` в `posts/Show.svelte`. | `resources/js/pages/posts/Show.svelte`, `docs/props-contract.md` | `assertInertia` по новым ключам; визуальная проверка 1280/375; `responsive.spec.ts` 4/4 (полоса не ломает вёрстку) |
| **9.4** ✅ `44c3111` | **E2E и документы.** Новый `tests/e2e/pool-rail.spec.ts` (пул виден, текущая обведена, клик ведёт с `?pool=`, ‹ ›, «×» после reload, мобильное раскрытие, родство). Обновить `PROGRESS.md` (раздел «В работе» → волна 9), статус `docs/design/pools/SPEC.md` → «реализовано». | `tests/e2e/pool-rail.spec.ts`, `docs/PROGRESS.md`, `docs/design/pools/SPEC.md` | Playwright зелёный; полный Pest; Pint; PHPStan; переводы; гейты фронта |

### Уточнение контракта к 9.1

`pools: { ulid, name }[]` — только для чипов (позиция/размер считаются для выбранного
пула, чтобы не делать N лишних запросов). Остальное — по `docs/design/pools/SPEC.md` §6:

```ts
pool: { ulid, name, position, total, posts: RailThumb[], prev, next } | null;
pools: { ulid: string; name: string }[];
kinship: { parent: RailThumb | null; children: RailThumb[]; children_total: number; siblings_count: number } | null;
```

`RailThumb` = `{ id, ulid, url, preview_url, rating, is_current }`; `url` — канонический
адрес по правилу D-1 (числовой для публичного, ULID для остальных), чтобы миниатюра
`unlisted`/`private` не вела на 404. `prev`/`next` = `{ id, ulid, url } | null`.

## 1a. Правки после приёмки (2026-12-02, `e709f06`)

Владелец нашёл два дефекта после выкладки; ревью 9.1/9.3 их пропустило (по коду
не видно ни «ниже фолда», ни реального размера шрифта).

1. **Возврат полосы.** Раньше «Показать полосу пула» была только в «Опциях» ниже
   медиа (`top ≈ 991 px` при 1280×900). Теперь при скрытой полосе над медиа —
   строка `post-rail-restore` с кнопкой (`role="status"`), дубль из «Опций» убран.
   В e2e добавлено `toBeInViewport()` и проверка отсутствия дубля.
2. **Подписи родства.** Оверлей 9 px на миниатюре заменён подписью под
   миниатюрой (10 px; родитель — `text-primary font-medium`, дети —
   `text-muted-foreground`), добавлен `data-slot="rail-caption"`.
   В чек-лист ревью: сверять размеры подписей со SPEC §5 и смотреть реальный
   размер в браузере, а не только код.

## 2. Порядок

1. **9.1** → Pest + PHPStan + Pint → Pro-ревью → коммит.
2. **9.2 + 9.3** (один набор файлов, два коммита: компонент, затем интеграция) →
   гейты фронта → Pro-ревью → коммиты.
3. **9.4** → e2e + полный прогон → Pro-ревью → коммит docs.
4. Выкладка на стенд — по команде владельца (`deploy-stand.sh --dry-run` → боевой).

## 3. Приёмка (гейты)

- `docker compose exec app php artisan test` (полный), PHPStan L7 — 0, Pint — PASS,
  `app:check-translations`;
- `svelte-check`, `tsc --noEmit`, Prettier, `vp check`, `npm run build`;
- Playwright: новый `pool-rail.spec.ts`, `responsive.spec.ts`, `posts-flow.spec.ts`;
- ручная проверка: пост в пуле (десктоп/мобильный), пост без пула, пост с родителем
  и детьми, несколько пулов, скрытие и возврат.

## 4. Риски

- **N+1 / вес страницы:** окно пула + родитель + дети — до +4 запросов и до 26
  превью; следим тестом числа запросов, превью `loading="lazy"` кроме первых 8.
- **Утечка видимости:** лента пула не должна показывать посты, которые зритель не
  может открыть; один источник правила (`visibleTo` + `guestSafe` + `active`).
- **Порядок пула:** `pool_post.sequence` может дублироваться/быть нулевым — фолбэк
  по `id`; позиция считается по видимым постам (как в Danbooru).
- **Высота страницы:** полоса добавляет 80–170 px; `max-h-[80vh]` у медиа и
  `responsive.spec.ts` ловят переполнение на 375.
- **SSR/гидрация:** localStorage читаем только в браузере (`$effect`/onMount-подобно),
  полоса рендерится сервером в развёрнутом/свёрнутом состоянии по CSS-брейкпоинту.

## 5. Не делаем в этой волне

- лента siblings (вариантов) — только счётчик «ещё N»;
- поля в API v1 (JSON:API) — только Inertia;
- sticky-полоса при прокрутке, prefetch соседних постов, редактирование пула из полосы;
- кэширование окна пула (сначала замер запросов и времени ответа).
