# Волна 7 — чипы фильтра и страница уведомлений

> Согласовано 2026-12-01 (владелец): объём — батчи 7.1–7.3. Поведенческое решение
> принято: **удаление чипа в фильтре применяет отбор сразу** (как «Очистить теги»).
> Источник истины по состоянию работ — `docs/PROGRESS.md`; бэклог — `TODO.md`.

## 0. Роли

| Роль | Инструмент | Задачи |
|---|---|---|
| Lead (DeepSeek-V4.1-Flash) | корневой агент | код, доки, гейты, коммиты (коммитит автор) |
| Pro | `pro_worker` (DeepSeek-V4.1-Pro) | ревью каждого код-батча перед коммитом |
| Локальная модель | `local_worker` (preset `local-ops`) | read-only команды, записи в журнал, если нужно |

Правила: один батч = один коммит; никто из детей не пушит и не переписывает историю;
`push` — за владельцем.

## 1. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **7.1** | Плотность чипов в поле фильтра: крестик `TagPill` — визуал 24px под глиф 12px, зона нажатия 44px невидимым расширением (`before:-inset-2.5`); контейнер `TagInput` `min-h-11` → `min-h-9` (строка ~36px) | `resources/js/components/tags/TagPill.svelte`, `resources/js/components/tags/TagInput.svelte`, `docs/design/responsive/SPEC.md` §2.6 | `/posts` с 2–3 чипами: строка ~36px, крестик вплотную к тексту, клик по крестику срабатывает; замер hit-зоны в браузере |
| **7.2** | Удаление чипа (✕ или Backspace) **сразу** применяет отбор: `TagInput` получает `onremove(newValue)`, `/posts` зовёт общий `applyFilters()` (теги + рейтинг + сортировка + период) | `TagInput.svelte`, `resources/js/pages/posts/Index.svelte`, `tests/e2e/filters-sidebar.spec.ts` | e2e: снять чип → URL без этого тега, остальные фильтры сохранены; «Применить» по-прежнему работает |
| **7.3** | Страница `/notifications`: список с пагинацией, фильтр «Все / Непрочитанные», отметка «прочитано» по одному и «прочитать все», ссылка «Все уведомления» в колокольчике | `routes/web.php`, `app/Http/Controllers/NotificationController.php`, `app/Http/Resources/JsonApi/NotificationResource.php`, `resources/js/pages/notifications/Index.svelte`, `resources/js/components/NotificationBell.svelte`, `lang/{ru,en}/common.php`, `docs/props-contract.md` | Pest: гость → 302; только свои уведомления; `filter=unread`; пагинация; `assertInertia` по ключам. e2e-смок: колокольчик → страница, отметка «прочитано» |

## 2. Порядок

1. 7.1 + 7.2 (один набор файлов, два коммита) → Pro-ревью → гейты.
2. 7.3 → Pro-ревью → Pest + гейты.
3. Обновить `docs/PROGRESS.md`, `TODO.md` (пункты «чипы», «уведомления» — закрыть),
   чек-лист — в «Сделано».

## 3. Приёмка (гейты)

- `docker compose exec app php artisan test` (Pest, полный прогон — перед финалом),
  `./vendor/bin/pint --test`, PHPStan L7;
- `npm run build`, `svelte-check`, `tsc --noEmit`, Prettier, `npm run format:check`,
  `vp check`, `app:check-translations`;
- Playwright: `filters-sidebar.spec.ts`, новый `notifications.spec.ts`,
  `responsive.spec.ts` (регресс вёрстки после уменьшения строки фильтра).

## 4. Открытые вопросы

- `push` 11+ коммитов и выкладка на стенд `lb.antipin.net` — за владельцем.
- Остаточный риск realtime (`churn` подписок в `useEcho.ts`) — вне волны 7.

## 5. Статус выполнения (2026-12-01)

- [x] 7.1 плотность чипов — `6cbce64`; доработка по замечанию владельца
      «крестик — часть овала»: чип стал единым овалом 26px с ✕ внутри
      (отдельный коммит после `fd841d3`)
- [x] 7.2 мгновенное применение отбора при снятии чипа — `6cbce64`
- [x] 7.3 страница `/notifications` — `fd841d3`
- [x] Попутно: PHPStan L7 на `main` был красным из волны 6 (5 ошибок в
      `PoolPostController`) — `8e7c035`
- [x] Pro-ревью батчей: блокеров нет; закрыты замечания — `type` в ресурсе
      переименован в `data.type` (единая форма с колокольчиком), порядок
      «новые первыми» и `filter=unread` в ссылках пагинации закреплены тестами,
      `read()` чужого уведомления отдаёт 404, лишний `latest()` убран
- [ ] `push` и выкладка на стенд — за владельцем
