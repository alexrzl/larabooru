# AI-фаза 6 — Базовые Svelte-компоненты (TypeScript)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 6». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 6. Базовые Svelte-компоненты (TypeScript)

> Все компоненты — с `<script lang="ts">`. Использовать shadcn-svelte как базу, где возможно (кнопки, инпуты, модалки, таблицы).

### 6.1. UI-kit
- [ ] `ui/Button.svelte` (primary/secondary/danger/ghost, размеры, loading)
- [ ] `ui/Input.svelte`, `ui/Textarea.svelte`, `ui/Select.svelte`, `ui/Checkbox.svelte`, `ui/Radio.svelte`
- [ ] `ui/Modal.svelte` (portal, ESC, focus trap)
- [ ] `ui/Dropdown.svelte`, `ui/Tooltip.svelte`
- [ ] `ui/Badge.svelte` (цвета по категориям тегов)
- [ ] `ui/Spinner.svelte`, `ui/Alert.svelte`
- [ ] `ui/Pagination.svelte`, `ui/EmptyState.svelte`
- [ ] `ui/Card.svelte`, `ui/Tabs.svelte`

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
