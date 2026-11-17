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
- [x] `ui/Modal.svelte` (portal, ESC, focus trap) — **есть** `ui/dialog/*` на bits-ui (portal, ESC, focus trap) — обёртка не создавалась
- [x] `ui/Dropdown.svelte`, `ui/Tooltip.svelte` — **есть** (`ui/dropdown-menu`, `ui/tooltip`)
- [x] `ui/Badge.svelte` (цвета по категориям тегов) — **есть** `ui/badge/Badge.svelte`; **добавлены** 5 вариантов категорий (`general`, `artist`, `copyright`, `character`, `meta` — ADR-0010)
- [x] `ui/Spinner.svelte`, `ui/Alert.svelte` — **есть** (`ui/spinner`, `ui/alert`)
- [x] `ui/Pagination.svelte` — **создан** `ui/pagination/Pagination.svelte`: курсорная пагинация (`next_cursor`/`prev_cursor`/`has_more`, ADR-0009) + тип `types/pagination.ts`
- [x] `ui/EmptyState.svelte` — **создан** (`ui/empty-state/EmptyState.svelte`: слоты `icon`/`action`)
- [x] `ui/Card.svelte`, `ui/Tabs.svelte` — Card **есть** (`ui/card`); Tabs **созданы** (`ui/tabs/{Tabs,TabsList,TabsTrigger,TabsContent}.svelte`, bits-ui)

**Проверки батча A (2026-11-17):** `svelte-check` — **0 ошибок / 0 предупреждений** · `npm run build` — OK · `php artisan test` — **248 passed** (1124 assertions) · PHPStan level 7 — 0 · `pint --test` — 344 файла. Новые тексты: `common.pagination_prev|next|label` (ru/en).

### 6.2. Формы и таблицы
- [ ] `forms/FormField.svelte`, `forms/FormError.svelte`
- [ ] `tables/DataTable.svelte`, `tables/DataTableRow.svelte`

### 6.3. Доменные компоненты
- [ ] `posts/PostCard.svelte` — поддержка видео: `<video>` для `file_ext` ∈ `webm`, `mp4`; `<img>` для остальных. Превью для видео — `PostFile.type = 'preview'` (кадр-обложка).
- [ ] `posts/PostGrid.svelte` — ленивая загрузка превью, для видео — постер, не автовоспроизведение.
- [ ] `tags/TagPill.svelte`, `tags/TagInput.svelte` (автодополнение через `/api/v1/tags/autocomplete`, debounce, типы) — **TagInput перенесён сюда из блока 4.4 Фазы 4** (решение 2026-11-17; эндпоинт автодополнения уже готов)
- [ ] `users/UserAvatar.svelte`
- [ ] `notes/NoteOverlay.svelte` (рендер `geometry` jsonb)
- [ ] `layout/Header.svelte`, `layout/Sidebar.svelte`, `layout/Footer.svelte`
- [ ] `layout/FlashMessages.svelte`

**Приёмка фазы 6:** каждый компонент виден на `pages/Dev/UiKit.svelte` (только dev) во всех состояниях; TypeScript не ругается.

---
