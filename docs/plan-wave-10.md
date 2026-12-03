# Волна 10 — родитель/дочерние посты и состав пула

> Запрос владельца 2026-12-03: «Реализована поддержка в постах parent_id /
> has_children, а настройки нет. В существующем Пуле нет возможности добавления
> или удаления постов».
> Согласовано: родителя меняют **автор и стафф** (право `update`, как сейчас);
> удаление из пула — **кнопка на карточке + подтверждение**.
> Источник истины по состоянию — `docs/PROGRESS.md`; бэклог — `TODO.md`.

## 1. Батчи

| ID | Что | Файлы | Приёмка |
|---|---|---|---|
| **10.1** | **Родитель/дочерние (сервер).** `PostHierarchyService`: `resolve()` id/ULID (регистр ULID не важен), `wouldCycle()` обход вверх (потолок 100 = «опасно»), `refresh()` пересчёт `has_children` под блокировкой строки родителя, запись без событий модели. `UpdatePostRequest` нормализует `parent_id`, запрещает «сам себе», циклы, невидимого и soft-deleted родителя. `UpdatePostAction` в транзакции пересчитывает флаг старого и нового родителя (блокировки в порядке id). `PostController::destroy` снимает флаг у родителя. | `app/Services/Posts/PostHierarchyService.php` (новый), `app/Http/Requests/UpdatePostRequest.php`, `app/Actions/Posts/UpdatePostAction.php`, `app/Http/Controllers/PostController.php` | Pest `PostParentTest` — 13 сценариев (id, ULID, нижний регистр, очистка, перенос, сам-себе, цикл, неизвестный/soft-deleted/чужой private, двое детей, стафф, удаление ребёнка) |
| **10.2** | **Родитель (UI).** Поле «Родительский пост» в табе «Основное» модалки редактирования: id или ULID, пусто — без родителя, ошибка под полем. | `resources/js/components/posts/PostEditModal.svelte`, `lang/{ru,en}/posts.php` | svelte-check/tsc/Prettier; e2e ставит и снимает родителя |
| **10.3** | **Состав пула.** Добавление по **id или ULID** (`prepareForValidation`), soft-deleted отклоняется; чужой `private`/`pending` — **422 с тем же текстом, что «не найден»** (403 раскрывал существование, ADR-0020). Удаление: кнопка под карточкой + `ConfirmDialog`, `router.delete`, список и `post_count` обновляются с сервера. | `app/Http/Requests/AddPostToPoolRequest.php`, `app/Http/Controllers/PoolPostController.php`, `resources/js/components/posts/PostGrid.svelte`, `resources/js/pages/pools/Show.svelte`, `lang/{ru,en}/{common,pools}.php` | Pest `PoolPostsTest` + `PoolPostVisibilityTest`; e2e `pool-posts.spec.ts` |
| **10.4** | **API v1.** `update` использует общий `UpdatePostRequest` (те же гварды, что в вебе), `destroy` пересчитывает `has_children`. | `app/Http/Controllers/Api/V1/PostController.php`, `tests/Feature/Api/PostParentApiTest.php` | Pest `PostParentApiTest` — 7 сценариев |
| **10.5** | **Тесты и документы.** Pest (web + API + пул), e2e, `PROGRESS.md`, `TODO.md`, этот план; скриншот кнопки удаления. | `tests/e2e/pool-posts.spec.ts`, docs | Полный Pest, PHPStan L7, Pint, переводы, гейты фронта, Playwright |

## 2. Инварианты

- Родитель и пост в пуле принимаются как **id, так и ULID**; ULID сравнивается без
  учёта регистра.
- `has_children` — производное от **неудалённых** детей; правится только через
  `PostHierarchyService::refresh()`; при удалении ребёнка (веб и API) флаг снимается.
- Родитель не может быть: самим постом, потомком (цикл), мягко удалённым,
  невидимым зрителю. Все три случая дают ошибку `parent_id` с текстом
  «не найден/недоступен» (без утечки существования).
- В пул нельзя добавить чужой `private`/`pending` пост; ответ неотличим от
  «пост не найден» (422).
- Кнопка «Убрать из пула» не перекрывает бейджи карточки (вынесена под карточку),
  тач-цель 44 px на мобильном.

## 3. Открытый вопрос (владельцу)

Что делать с детьми при **удалении родителя**? Сейчас `parent_id` у детей остаётся
указывать на мягко удалённый пост: на странице ребёнка полоса родства теряет
родителя (`kinship.parent = null`), но `siblings_count` продолжает считать братьев
и сестёр. Варианты: (а) оставить как есть; (б) при удалении чистить `parent_id`
у детей (и `has_children`); (в) запрещать удаление родителя с детьми. Решение —
за владельцем.

## 4. Приёмка

- `docker compose exec app php artisan test` — полный прогон;
- PHPStan L7 — 0, Pint, `app:check-translations`;
- svelte-check 0/0, tsc 0, Prettier, `vp check`, `npm run build`;
- Playwright: `pool-posts.spec.ts`, `pool-rail.spec.ts`, `responsive.spec.ts`.
