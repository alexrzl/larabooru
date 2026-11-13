# AI-фаза 7 — Inertia-страницы (CRUD)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 7». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 7. Inertia-страницы (CRUD)

> Без сложной логики. Real-time, drag&drop, интерактив — в `TZ_DEVELOPER.md`.
> Все страницы — `resources/js/pages/{Module}/{Page}.svelte` с `lang="ts"`.

### 7.1. Аутентификация (уже есть в starter kit — адаптировать)
- [ ] `pages/auth/Login.svelte`, `Register.svelte`, `ForgotPassword.svelte`, `ResetPassword.svelte`, `VerifyEmail.svelte`

### 7.2. Профиль
- [ ] `pages/profile/Show.svelte`, `Edit.svelte`, `Blacklist.svelte`, `Subscriptions.svelte`

### 7.3. Посты
- [ ] `pages/posts/Index.svelte` (сетка + фильтры + пагинация)
- [ ] `pages/posts/Show.svelte` (пост + теги + комментарии + заметки + видео)
- [ ] `pages/posts/Create.svelte` (базовая форма без drag&drop)
- [ ] `pages/posts/Edit.svelte`
- [ ] `pages/posts/Favorites.svelte`

### 7.4. Теги
- [ ] `pages/tags/Index.svelte`, `Show.svelte`, `Edit.svelte`, `Aliases.svelte`, `Implications.svelte`

### 7.5. Художники
- [ ] `pages/artists/Index.svelte`, `Show.svelte`, `Edit.svelte`

### 7.6. Комментарии
- [ ] `pages/comments/Index.svelte` (модерация)
- [ ] `comments/CommentList.svelte`, `comments/CommentForm.svelte`

### 7.7. Форум
- [ ] `pages/forum/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte`

### 7.8. Пулы
- [ ] `pages/pools/Index.svelte`, `Show.svelte`, `Create.svelte`, `Edit.svelte`

### 7.9. Заметки
- [ ] `pages/notes/Index.svelte` (модерация)
- [ ] `notes/NoteEditor.svelte` (базовая форма координат + текст)

### 7.10. DMail
- [ ] `pages/dmails/Index.svelte`, `Show.svelte`, `Create.svelte`

### 7.11. Админка
- [ ] `pages/admin/users/Index.svelte`, `Show.svelte`
- [ ] `pages/admin/bans/Index.svelte`, `Create.svelte`
- [ ] `pages/admin/ip-bans/Index.svelte`, `Create.svelte`
- [ ] `pages/admin/flagged/Index.svelte` (без real-time)
- [ ] `pages/admin/jobs/Index.svelte`
- [ ] `pages/admin/analytics/Dashboard.svelte` (заглушка)
- [ ] `pages/admin/settings/Index.svelte`

**Приёмка фазы 7:**
- все страницы открываются;
- формы отправляются через Inertia;
- ошибки валидации и flash-сообщения отображаются;
- **для страниц из `docs/props-contract.md` — props в контроллере и `interface Props` в Svelte совпадают с контрактом;**
- **для остальных страниц — `interface Props` присутствует и заполнен по образцу Resources.**

---
