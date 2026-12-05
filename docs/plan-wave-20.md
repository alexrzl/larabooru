# Волна 20 — мастер удаления родительского поста

> Решение владельца 2026-12-05 (вопросы после разбора):
> — при удалении из пула — спрашивать «только этот пост / вместе с дочерними» (волна 21);
> — в пуле показывать «вариант» и «родитель вне пула» (волна 21);
> — при удалении **поста-родителя** — мастер: оставить детей самостоятельными /
>   назначить нового родителя / по каждому пулу «оставить», «очистить состав» или
>   «удалить пул»; решения только в момент удаления (без отложенного состояния).

## 1. Что уже есть

- `PostController::destroy` — транзакция: `lockForDeletion()` (пост, родитель, все
  дети одним `FOR UPDATE ORDER BY id`), `detachChildren()`, soft delete,
  `refresh()` флагов; повтор при остаточном deadlock (`attempts = 3`).
- `PostPolicy::delete` требует `posts.delete` — это только moderator/admin;
  `PostPolicy::update` для стаффа разрешает любые посты, `PoolPolicy::update/delete`
  — владелец пула или стафф. Значит мастер доступен стаффу, и все действия
  (reparent детей, очистка/удаление пулов) ему разрешены.
- На странице поста уже есть `kinship.children` (до 12 миниатюр: id, ulid, url) и
  `pools` (ulid, name) — отдельные props не нужны, контракт `Posts/Show` не меняется.
- В `PostEditModal` удаление — `ConfirmDialog` с предупреждением `childCount > 0`.

## 2. Поведение мастера

Триггер: `can.delete && (childCount > 0 || pools.length > 0)` — вместо простого
подтверждения открывается `DeletePostDialog`.

**Шаг «семья» (глобально):**
- «Оставить детей самостоятельными» — текущее поведение (`parent_id = null`).
- «Назначить нового родителя» — выбор одного из детей; остальные дети (включая
  soft-deleted, как и `detachChildren`) переходят на него, выбранный становится
  корнем. Явное предупреждение: связь глобальная — изменится во всех пулах и на
  страницах постов.

**Шаг «пулы» (по каждому пулу поста отдельно):**
- «Оставить пул» — после удаления поста в пуле останутся его посты;
- «Очистить состав» — пул остаётся, все посты убираются из него;
- «Удалить пул» — пул удаляется (необратимо, посты остаются на сайте).

По умолчанию — «оставить» везде (обратная совместимость: старый DELETE без тела
работает как раньше).

## 3. Батчи

| ID | Что | Файлы |
|---|---|---|
| **20.1** | План + `reparentChildren()` | `docs/plan-wave-20.md`, `app/Services/Posts/PostHierarchyService.php` |
| **20.2** | Запрос и действие удаления | `app/Http/Requests/DeletePostRequest.php`, `app/Actions/Posts/DeletePostAction.php`, `app/Http/Controllers/PostController.php` |
| **20.3** | Мастер в UI | `resources/js/components/posts/DeletePostDialog.svelte`, `PostEditModal.svelte`, `pages/posts/Show.svelte` |
| **20.4** | Переводы | `lang/ru/posts.php`, `lang/en/posts.php` |
| **20.5** | Тесты | `tests/Feature/Posts/DeletePostFamilyTest.php` |
| **20.6** | Гейты, Pro-ревью, стенд | Pest/PHPStan/Pint/переводы/svelte-check/tsc/Prettier/`vp check`/build, деплой, живая проверка |

## 4. Серверная часть

`DeletePostRequest`:
- `family_action: keep|reparent` (по умолчанию `keep`);
- `new_parent_ulid` — обязателен при `reparent`, должен быть **ребёнком**
  удаляемого поста и не soft-deleted;
- `pool_actions[]: {ulid, action}` — `keep|clear|delete`, пул обязан быть в составе
  поста; дубликаты запрещены; права проверяются в действии
  (`PoolPolicy::update/delete`) → 403.

`DeletePostAction::execute(actor, post, familyAction, newParentUlid, poolActions)`:
1. `lockForDeletion()` (как сейчас);
2. `reparentChildren()` **или** `detachChildren()`;
3. по пулам: `clear` → `detach()` всех постов + пересчёт `post_count`; `delete` →
   `$pool->delete()` (посты остаются);
4. `$post->delete()`, `refresh($oldParentId)`.

`reparentChildren($oldParentId, $newParentId)` в `PostHierarchyService`:
- блокировки в порядке id (тот же `lockPostsInIdOrder`, защита от AB-BA);
- `parent_id` всех детей (включая soft-deleted) → новый родитель, у нового
  родителя `parent_id = null`;
- `has_children`: старый родитель — `false`, новый — по неуд. детям;
- сброс кэша `post:{id}` у затронутых постов.

## 5. Инварианты

- Схема БД не меняется; `pool_post` не трогаем, кроме явных `clear/delete`.
- Старый контракт DELETE без тела сохраняется: `keep` + все пулы «оставить».
- Все действия — в одной транзакции с текущими блокировками; при ошибке валидации
  ничего не меняется.
- `Posts/Show` props не меняются: детей и пулы берём из существующих `kinship` и
  `pools` (до 12 детей в списке, но reparent применяется ко **всем** детям —
  в тексте «все N»).
- Мягко удалённые дети участвуют в reparent так же, как в `detachChildren`.
- Удаление пула — только `PoolPolicy::delete`; очистка — `update`.

## 6. Осознанно вне волны

- Отложенный мастер для случая «родителя удалил модератор, владелец пула не видел»
  (потребует оставлять `parent_id` на soft-deleted пост и заглушку в пуле) —
  отдельная волна.
- Удаление из пула с выбором «вместе с дочерними» и бейджи «вариант / родитель вне
  пула» — **волна 21**.
- Reparent на произвольный пост (не ребёнка) — не даём: только дети.
- E2E-тесты мастера — граница AI; покрываем HTTP-тестами и ручной проверкой.

## 7. Приёмка

- HTTP-тесты: reparent всех детей и флаги, keep, очистка пула, удаление пула,
  несколько пулов, невалидный ребёнок/пул, чужой пул (403);
- старые `PostParentTest` и `PoolPostsTest` зелёные (поведение по умолчанию не
  изменилось);
- полный Pest, PHPStan L7, Pint, переводы 478/478, svelte-check/tsc/Prettier/
  `vp check`/build;
- Pro-ревью без блокеров, стенд выложен, мастер проверен на живом.

## 8. Pro-ревью 2026-12-05

**Вердикт: OK с замечаниями** (`deepseek-account/deepseek-v4-pro`, high).
Блокеров нет; транзакция, блокировки, reparent и действия по пулам признаны
корректными. Внесено:

- `low` — при `keep`/DELETE без тела `post_count` пула с удалённым постом
  оставался завышенным (строка `pool_post` жива, а счётчик считает только
  неудалённые). Действие теперь пересчитывает **все** пулы поста, а не только
  очищенные; тест «keeping the post in a pool recomputes its post_count».
- `low` — подпись «все N детей» не говорила, что выбрать можно только из первых
  12; текст уточнён (`delete_children_note`).
- `low` — добавлены тесты: 403 обычному пользователю, reparent с мягко удалённым
  ребёнком, reparent + удаление пула в одном запросе, невалидные типы тела.
- `nit` — `pool_actions`-строка больше не приводится молча к `[]` (fail-closed,
  422 вместо «тихого keep»); `family_action` в действии проверяется явно;
  `reparentChildren` отказывает мягко удалённому новому родителю (защита в
  глубину); в UI добавлен `onError` с текстом первой ошибки 422.

Проверено и признано корректным: единая транзакция с `attempts = 3`, вложенные
savepoint'ы, порядок блокировок id (нет нового AB-BA), `withTrashed` при
reparent, `has_children` старого/нового, права `PoolPolicy` (403), проверка
«пул в составе поста» до и под блокировкой, `clear/delete/keep`, cascade
`pool_post`, `router.delete({ data })`, обратная совместимость DELETE без тела,
приватность (`visibleTo`/`PoolPolicy::view`), доступность мастера
(`fieldset/legend/label`, focus-trap), `Posts/Show` props не менялись.
