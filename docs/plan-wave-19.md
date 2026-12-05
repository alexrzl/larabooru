# Волна 19 — a11y-прогон вживую

> Запрос владельца 2026-12-05: «a11y-прогон вживую». До этого пункт
> `TODO.md` висел как «закрыто по коду в волне 3, в браузере не проверялось».
>
> Источник истины по состоянию — `docs/PROGRESS.md`; бэклог — `TODO.md`;
> отчёт и чек-лист — `docs/a11y-live-check.md`.

## 1. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **19.0** | Этот план + диагностический скрипт | `docs/plan-wave-19.md`, `larabooru.develop/scripts/a11y-live-check.mjs` | можно повторить прогон одной командой |
| **19.1** | Playwright-сценарии против стенда: skip-link, Tab, ловушки фокуса (модалка, мобильная панель), комбобокс, фокус после 422 | `scripts/a11y-live-check.mjs` | 11/11 PASS на стенде |
| **19.2** | axe-core (WCAG 2.1 A/AA) по 5 публичным и 4 стафф-страницам | тот же скрипт | 0 нарушений critical/serious |
| **19.3** | Исправления найденного | `app.ts`/`FocusFirstError.svelte`, `PostCard.svelte`, `AppLayout.svelte`, `posts/Show.svelte`, `TagHistoryDialog.svelte`, `TagColorsDialog.svelte`, `admin/jobs/Index.svelte`, `lang/{ru,en}/posts.php` | каждая находка закрыта, повторный прогон зелёный |
| **19.4** | Отчёт + чек-лист для NVDA/VoiceOver, закрытие пункта TODO | `docs/a11y-live-check.md`, `TODO.md` | владельцу есть что прогнать руками |
| **19.5** | Гейты, Pro-ревью, коммит, push, стенд | — | Pest/PHPStan/Pint/переводы/svelte-check/tsc/Prettier/`vp check`/build |

## 2. Найденные нарушения (и что с ними)

1. `serious` **color-contrast** — подвал (`text-muted-foreground/70`, 2.84:1) и
   «Предыдущий/Следующий» без соседа (`opacity-50`, 2.02:1). Убраны ослабления.
2. `serious` **label-content-name-mismatch** ×25 на `/posts` — `aria-label`
   карточки поста не содержал видимый текст. Убран; «Пост #N» — скрытым
   текстом (`posts.post_card_id`).
3. **Фокус после 422** (WCAG 3.3.1) — не ставился. `FocusFirstError`:
   `page.props.errors` → `tick()` → фокус + `aria-invalid`/`aria-describedby`.
   `router.on('error')` не годится: Fortify отвечает 302, а не 4xx.
4. `serious` **nested-interactive** ×60 на `/tags` — `DialogTrigger` без
   `asChild` давал `<button>` в `<button>`. Исправлено на `asChild`.
5. `serious` **button-name** на `/admin/jobs` — у `SelectTrigger` статуса не
   было имени; добавлен `aria-label`.

## 3. Инварианты

- **Автоматика не заменяет скринридер**: axe-ноль и Playwright-сценарии — это
  «разметка и фокус корректны», а не «озвучивание понятно». Ручной чек-лист
  в `docs/a11y-live-check.md` §5 остаётся за владельцем.
- **Не ломать клавиатурные сценарии и e2e-селекторы**: `DialogTrigger asChild`
  не меняет `data-test`/`onclick`; у карточки поста остаётся `data-slot` и
  прежний визуальный вид, меняется только доступное имя.
- **Фокус после ошибки — только по реальным ошибкам формы**: компонент
  срабатывает по смене набора `page.props.errors`; фоновые partial-reload и
  realtime не должны дёргать фокус.
- **Скрипт — диагностический, не тест**: в CI не входит, `axe-core` ставится
  `--no-save` и не попадает в `package.json`/lock.
- Тёмная тема: axe прогоняется в светлой; контраст схем — отдельный
  `npm run contrast:check` (ADR-0022).

## 4. Что осознанно вне объёма

- Полный WCAG-аудит (AAA, когнитивная нагрузка, время, движение) — отдельная
  задача.
- Автоматизация скринридера (NVDA/VoiceOver) в CI — нецелесообразно.
- Замена `aria-label` на `aria-labelledby` во всех селектах: правится по месту,
  когда появляется видимая метка; сейчас достаточно `aria-label`.
- E2E-тесты a11y в репозитории: граница AI (E2E — за разработчиком); скрипт
  остаётся ручным.

## 5. Приёмка

- `scripts/a11y-live-check.mjs`: 11/11 PASS на стенде;
- axe: 0 critical/serious на 5 публичных и 4 стафф-страницах;
- локальные гейты зелёные (Pest, PHPStan, Pint, переводы, svelte-check, tsc,
  Prettier, `vp check`, build);
- `docs/a11y-live-check.md` — отчёт, команды повторного прогона, чек-лист
  NVDA/VoiceOver для владельца.

## 6. Pro-ревью 2026-12-05

**Вердикт: OK с замечаниями** (`deepseek-account/deepseek-v4-pro`, high).
Блокеров нет; закрыты оба `medium` и важные low/nit:

- `medium` — дедупликация по набору имён не фокусировала **повторную** ошибку
  (retry с тем же `email` — типичный сценарий входа). Теперь дедуп по объекту
  `errors`, сброс на пустых: повторная попытка снова ставит фокус. Скрипт
  проверяет это вторым неверным входом.
- `medium` — `aria-describedby` не работал на auth-формах: `InputError`
  рендерился без `id`. Добавлены `id="<field>-error"` на Login/Register/
  ForgotPassword/ResetPassword/ConfirmPassword; скрипт ассертит и
  `aria-invalid`, и непустой текст по `aria-describedby`.
- `low` — вместо `tick()` два `requestAnimationFrame` (форма-сосед рендерится
  после этого пустого компонента); `aria-invalid` ставится на **все** поля
  с ошибками и снимается при следующем наборе/пустых; точечные ключи
  (`ids.0` → `ids[0]`); `aria-describedby` мёржится, а не перетирается.
- `nit` — у ♥-бейджа «в избранном» `aria-hidden` (декоративный символ в имени
  ссылки); скрипт требует `A11Y_BASE_URL` (без дефолта на стенд), helper
  `focused()` без затенения, `inDialog=false` при `null`; отсутствие
  `axe-core` печатает предупреждение.

Проверено и признано корректным: `$effect` не зацикливается (`lastErrors` —
обычный `let`), `page` в Inertia v3 реактивен; фоновые reload с теми же
`errors` фокус не трогают; e2e-селекторы не зависят от `aria-label` карточки;
`DialogTrigger asChild` пробрасывает `onclick`/`aria-expanded`/`data-state`;
`SelectTrigger` с `aria-label` — корректный минимальный фикс; контраст AA во
всех темах.
