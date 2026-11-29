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
