# Аудит адаптивной вёрстки — сводка и план фиксов

> Стандарт — `docs/design/responsive/SPEC.md` (согласован 2026-11-29). Аудит — три
> Flash-субагента по областям `layouts`+`ui`, `pages`, `components` (не `ui`).

## 1. Итог

| Категория | Кол-во | Комментарий |
|---|---|---|
| Правило 8 — тач-цели < 44px | **системно** | корень — базовые размеры `Button` (`h-8/h-9/h-10`, icon 36px) + ~15 точечных контролов |
| Правило 9 — движение без `motion-reduce` | ~25 | массовый, механический, низкий риск |
| Правило 5 — медиа без `max-w-full` | 3 | `UploadZone` (med), 2 миниатюры 40px (low) |
| Правило 4 — `overflow-auto` на списке | 1 (med) | `UserPicker` выпадающий список |
| Правило 3 — фикс. ширина ≥288px | 1 (med) | `NotificationBell` `w-80` |
| Правило 7 — текст без `min-w-0`/`truncate` | 4 (low) | Badge, AlertDescription, CardTitle, PostCard-тег, TagResolutionHint |
| Правило 6 — grid без базы `grid-cols-1` | 4 (low) | Home, UiKit, ColorSchemeTabs, NoteEditor |
| Вне чек-листа (SPEC §2.2/§1) | 2 (low) | Dashboard `xl:` (резерв), Dashboard `<Link>` растянут |

## 2. Приоритезированный план фиксов

### Батч A — точечные med (не зависят от решения по Button)
1. `NotificationBell.svelte:91` — `w-80` → `w-80 max-w-[min(20rem,calc(100vw-1rem))]`.
2. `UserPicker.svelte:136` — `overflow-auto` → `overflow-y-auto overflow-x-hidden`.
3. `UploadZone.svelte:160,163` — превью `+ max-w-full` (видео `+ h-auto`).
4. `artists/Show.svelte:74` — URL-ссылка `+ break-all` (или `break-words`) + `min-w-0`.
5. `posts/Show.svelte:674` — иконка «избранное» `size-11` (тач-цель).
6. `admin/users/Index.svelte:86` — кнопка `h-9` → `h-11`.

### Батч B — тач-цели контролов (после решения по Button)
- Точечные: `SidebarTags +/−`, `TagPill ✕`, `TagInput ✕/копировать`, `NotificationBell` колокольчик, `AppSidebarHeader` аккаунт, `ThemeToggle`, `AppearanceTabs`, `VoteWidget`, `DialogContent ✕`, `SidebarTrigger`, `TwoFactorSetupModal` копировать.
- Системное — `Button` (см. §3 «решение владельца»).

### Батч C — motion-reduce (низкий риск, массово)
Добавить `motion-reduce:transition-none`/`motion-reduce:animate-none` ко всем
`transition-*`/`animate-*` из отчётов (Button, Badge, Select, Tooltip, Tabs, TextLink,
TwoFactor*, ThemeToggle, PostCard, EntityModal прогресс, AppSidebarHeader и т.д.).

### Батч D — low: текст/медиа/grid
`Badge` truncate, `AlertDescription` min-w-0+break-words, `CardTitle` min-w-0,
`PostCard` тег `min-w-0 max-w-full`, `TagResolutionHint` break-words, 40px-миниатюры
`max-w-full`, `grid-cols-1`-базы (Home/UiKit/ColorSchemeTabs/NoteEditor),
Dashboard `xl:`→`lg:`, Dashboard `<Link>` в `items-start`.

## 3. Решение владельца (блокирует батч B)

`Button` (`components/ui/button/Button.svelte`) имеет `default h-9` (36px), `sm h-8`
(32px), `lg h-10` (40px), `icon h-9 w-9` — всё ниже 44px. Варианты:
- **(а)** поднять визуальные высоты до 44px (`h-11`/`min-h-11` для default/icon/lg; `sm` — оставить как есть для плотных таблиц) — просто, но кнопки станут заметно крупнее;
- **(б)** сохранить визуал, расширить зону нажатия обёрткой/`::before` — без изменения вида, но сложнее и рискованнее в плотных местах;
- **(в)** принять `sm`-кнопки как исключение для плотных таблиц/инлайн-действий, остальные — 44px.

## 4. Замер V11 (2026-11-30): 375 / 768 / 1024 / 1440

Прогон Playwright по страницам `/`, `/posts`, `/tags`, `/pools`, `/forum`, `/login`,
`/posts/{ulid}` (гость). Автоматизировано в `tests/e2e/responsive.spec.ts` (входит в
CI-джобу e2e, T10).

**Найдено и починено:**
- 768px, `/` и `/posts`: ряд «Применить / Сбросить всё» вылезал за вьюпорт
  (right = 921 при ширине 768) и обрезался `overflow-x-clip` у `AppContent`.
  Причина — `grid-cols-[2fr_1fr_1fr_auto]` без `min-w-0` у детей (колонка `auto`
  не сжималась). Фикс: `min-w-0` у трёх полей формы, `flex-wrap` у ряда кнопок.
- Те же классы продублированы в `tags/Index.svelte` — поправлены заодно.

**После фикса:** горизонтального скролла нет ни на одном вьюпорте; контента,
вылезающего за вьюпорт мимо прокручиваемого контейнера, нет; медиа вписаны.
`/tags` на 375px скроллит таблицу внутри `overflow-x-auto` — по SPEC §2.4 это
разрешённый случай (таблица данных), страница при этом не скроллится.

**Остаётся (тач-цели, §2.6) — решение владельца принято 2026-11-30, сделано:**

| Где | Было | Стало |
|---|---|---|
| `ui/input/Input.svelte` (база) | `h-9` = 36px | `h-11` (44px); заодно `SidebarSearch`, поля поиска в `artists/Index`, `admin/users`, `BanModal`, `IpBanModal`, `UserModal`, `NoteEditor`, `TagColorsPanel`, `admin/analytics/Dashboard` |
| `TagInput` (поле фильтра тегов) | `min-h-11` (44px), чип 24px | **44px** (`min-h-11` + `py-1`) — как остальные контролы строки (единый стандарт, решение владельца 2026-12-01); чип — единый овал 30px с ✕ внутри, крестик сохраняет зону 44×44, сервисные иконки `p-2` (30px) |
| `SidebarTags` — заголовок группы | 25px (`min-h-8` + `sm:min-h-0`) | `min-h-8` (32px) — оставлен компактным по решению владельца |
| `SidebarTags` — строка тега (`+`/`−` и название) | `+`/`−` 44×44, название 20px | `+`/`−` **24×24**, название `min-h-6`: 44px-строки признаны «слишком много воздуха» (решение владельца 2026-11-30) |
| `SidebarTrigger` | 33×44 (сжимался flex) | 44×44 (`shrink-0`) |
| Кнопки `size="sm"` (быстрые фильтры, «Войти») | 32px | **исключение, закреплено в SPEC §2.6** |

**Осознанно оставлено меньше 44px** (зафиксировано в SPEC §2.6): ячейки OTP
(`InputOTPSlot` 36×36 — сетка цифр), `th` таблиц (не контрол), иконочный режим
свёрнутого сайдбара (`SidebarMenuButton` 32px, десктопная мышь), inline-ссылки в тексте,
сервисные иконки в поле тегов (30px — плотный ряд, расширение зон дало бы наложение).

**Замер после волны 7 (2026-12-01):** в строке фильтров `/posts` все контролы одной
высоты — 44px (`Теги`, `Рейтинг`, `Сортировка`, `Применить`), низ выровнен. Чип —
единый овал 30px с крестиком внутри (зазор подпись→✕ 4px); кнопка крестика 20px,
зона нажатия 44×44 (клик в 2px левее видимой кнопки снимает чип). На 375px центры
соседних крестиков в 57px, зоны не перекрываются, клик в зазор между чипами ничего
не снимает. Скриншот для аудита: [`filters-row-2026-12-01.png`](filters-row-2026-12-01.png).
