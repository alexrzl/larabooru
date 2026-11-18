# AI-фаза 6 — Базовые Svelte-компоненты (TypeScript)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 6». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 6. Базовые Svelte-компоненты (TypeScript)

> Все компоненты — с `<script lang="ts">`. Использовать shadcn-svelte как базу, где возможно (кнопки, инпуты, модалки, таблицы).

### 6.1. UI-kit ✅ (2026-11-17)
> **Решение 2026-11-17:** компоненты, уже закрытые shadcn-svelte и стартер-китом, не дублируются — они отмечены как «есть». Создавались только отсутствующие. Визуальная проверка — на странице приёмки `pages/Dev/UiKit.svelte` (батч C): сейчас компоненты типизированы и компилируются, но нигде не отрисованы.

- [x] `ui/Button.svelte` (primary/secondary/danger/ghost, размеры, loading) — **есть** `ui/button/Button.svelte` (`default`=primary, `secondary`, `destructive`=danger, `ghost`, `outline`, `link`; размеры `sm|default|lg|icon`). **Добавлено:** `loading` (спиннер + `disabled` + `aria-busy`)
- [x] `ui/Input.svelte`, `ui/Select.svelte`, `ui/Checkbox.svelte` — **есть** (`ui/input`, `ui/select`, `ui/checkbox`)
- [x] `ui/Textarea.svelte` — **создан** (`ui/textarea/Textarea.svelte`, `$bindable` value)
- [x] `ui/Radio.svelte` — **созданы** `ui/radio/RadioGroup.svelte` + `ui/radio/Radio.svelte` (bits-ui `RadioGroup`: ARIA, клавиатура, `label`/`description`)
- [x] `ui/Modal.svelte` (portal, ESC, focus trap) — **есть** `ui/dialog/*`, **переписаны на примитивы bits-ui 2026-11-18**: `Portal` + `Overlay` + `Content` (EscapeLayer → закрытие по ESC, FocusScope → focus trap, ScrollLock, DismissibleLayer → клик по подложке), `Title`/`Description` дают `aria-labelledby`/`describedby`. Обёртка `ui/Modal.svelte` не создавалась
- [x] `ui/Dropdown.svelte`, `ui/Tooltip.svelte` — **есть** (`ui/dropdown-menu`, `ui/tooltip`)
- [x] `ui/Badge.svelte` (цвета по категориям тегов) — **есть** `ui/badge/Badge.svelte`; **добавлены** 5 вариантов категорий (`general`, `artist`, `copyright`, `character`, `meta` — ADR-0010)
- [x] `ui/Spinner.svelte`, `ui/Alert.svelte` — **есть** (`ui/spinner`, `ui/alert`)
- [x] `ui/Pagination.svelte` — **создан** `ui/pagination/Pagination.svelte`: курсорная пагинация (`next_cursor`/`prev_cursor`/`has_more`, ADR-0009) + тип `types/pagination.ts`
- [x] `ui/EmptyState.svelte` — **создан** (`ui/empty-state/EmptyState.svelte`: слоты `icon`/`action`)
- [x] `ui/Card.svelte`, `ui/Tabs.svelte` — Card **есть** (`ui/card`); Tabs **созданы** (`ui/tabs/{Tabs,TabsList,TabsTrigger,TabsContent}.svelte`, bits-ui)

**Проверки батча A (2026-11-17):** `svelte-check` — **0 ошибок / 0 предупреждений** · `npm run build` — OK · `php artisan test` — **248 passed** (1124 assertions) · PHPStan level 7 — 0 · `pint --test` — 344 файла. Новые тексты: `common.pagination_prev|next|label` (ru/en).

### 6.2. Формы и таблицы ✅ (2026-11-17)
- [x] `forms/FormField.svelte` — **создан** (label + hint + error, `aria-describedby` по `id` поля); `forms/FormError.svelte` — **покрыт** `components/InputError.svelte` (starter kit): добавлен проп `id`, обёртка не создавалась
- [x] `tables/DataTable.svelte`, `tables/DataTableRow.svelte` — **созданы**: описательные колонки (`types/table.ts`), кастомный рендер ячейки снипетом `cell`, пустое состояние через `EmptyState`

### 6.3. Доменные компоненты ✅ (2026-11-17)
- [x] `posts/PostCard.svelte` — **создан**: `<video>` для `file_ext` ∈ `webm|mp4` (постер — `preview_url`, т.е. кадр `post_files.type='preview'`; источник — `sample_url`, WebM-транскод Фазы 3), `<img loading="lazy">` для остальных; бейджи рейтинга/score/избранного, теги снизу
- [x] `posts/PostGrid.svelte` — **создан**: 2/3/4/5 колонок, первые 8 карточек сразу (`eager`), остальные лениво; видео без автовоспроизведения (`preload="none"`/`metadata` + постер); пустое состояние через `EmptyState`
- [x] `tags/TagPill.svelte` — **создан**: цвет по категории (`Badge`), счётчик, ссылка, крестик с `$t('common.tags_remove')`
- [x] `tags/TagInput.svelte` — **создан**: `value` = `tags_string` (ADR-0010, как в `StorePostRequest`), debounce 200 мс, `GET /api/v1/tags/autocomplete` через Wayfinder-хелпер `@/routes/api/tags`, чипсы через `TagPill`, клавиши ↑/↓/Enter/Escape/Backspace, `role="combobox"`, лимит тегов
- [x] `users/UserAvatar.svelte` — **создан**: `ui/avatar` + инициалы-fallback, размеры `sm|default|lg`
- [x] `notes/NoteOverlay.svelte` — **создан**: 4 типа геометрии (прямоугольник/точка — div в процентах, полигон/линия — SVG `viewBox="0 0 100 100"`), только `is_active`, `pointer-events-none` (родитель — `relative`)
- [x] `layout/Header.svelte`, `layout/Sidebar.svelte`, `layout/Footer.svelte` — **покрыты** стартер-китом: `components/AppHeader.svelte`, `components/AppSidebar.svelte`, `components/NavFooter.svelte` + футер в `layouts/AppLayout.svelte`
- [x] `layout/FlashMessages.svelte` — **покрыт** `components/ui/sonner` (`Toaster` в `AppSidebarLayout`/`AppHeaderLayout`) + `lib/flash-toast.ts`

**Проверки батча B (2026-11-17):** `svelte-check` — **0/0** · `npm run build` — OK · `php artisan test` — **248 passed** · PHPStan 0 · `pint --test` — 344 файла. Новые тексты: `common.tags_placeholder|remove|suggestions` (ru/en).

### Батч C — приёмка ✅ (2026-11-17)
- [x] `pages/Dev/UiKit.svelte` — **создана**: все компоненты 6.1–6.3 во всех состояниях (Button: 6 вариантов × размеры + `loading`/`disabled`; Badge: общие + 5 категорий; Input/Textarea/Select/Checkbox/Radio (включая `disabled` и `description`); Dialog с `asChild`-триггером; Dropdown; Tooltip (bits-ui Root/Trigger/Provider); Spinner; Alert (обычный и destructive); FormField (hint / error+required); InputError; Card; Tabs; EmptyState; Pagination (первая/средняя/последняя/disabled); DataTable (данные + пустое состояние); UserAvatar (3 размера, с аватаром и без); TagPill (категории, счётчик, ссылка, удаление); TagInput (заполненный и пустой); PostCard (изображение, видео, 3 рейтинга, избранное); PostGrid (сетка + пустое состояние); NoteOverlay (4 типа геометрии, неактивная заметка не рендерится)). Демо-медиа (превью постов, аватар, кадр видео) — **SVG data-URI**: страница приёмки не зависит ни от наличия файлов в dev-БД, ни от `GET /media/...` (первая версия использовала плейсхолдерные пути `/media/...`, и карточки показывали пустые рамки — исправлено 2026-11-18)
- [x] Маршрут `GET /dev/ui-kit` — `routes/web.php`, регистрируется в `local` (и в тестах, чтобы приёмка была в CI); в prod маршрута нет
- [x] Селектор цветовых схем `ColorSchemeTabs` вверху страницы (ADR-0022) — компоненты можно смотреть во всех палитрах и в обоих режимах
- [x] Тест `tests/Feature/DevUiKitTest.php` — `assertInertia(component('Dev/UiKit'))`

**Проверки батча C (2026-11-17):** `svelte-check` — **0/0** · `npm run build` — OK · `php artisan test` — **249 passed** (1132 assertions) · PHPStan 0 · `pint --test` — 345 файлов.

**Приёмка фазы 6:** каждый компонент виден на `pages/Dev/UiKit.svelte` (только dev) во всех состояниях; TypeScript не ругается.

**Фаза 6 закрыта 2026-11-17** (батчи A, B, C). Дальше — AI-Фаза 7 (Inertia-страницы CRUD): она же разблокирует оставшиеся пункты real-time 5.4 (подписки на `post.{ulid}`, `forum.topic.{ulid}`, `user.{id}.jobs`, `moderation.queue`).

---
