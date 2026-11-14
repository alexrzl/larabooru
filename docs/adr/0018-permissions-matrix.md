# ADR-0018. Полная матрица разрешений

- **Статус:** принято (2026-11-14)
- **Связано:** `TZ_DEVELOPER.md` 5.1–5.3, `docs/dev-phase-02.md` 2.2, ADR-0002 (RBAC)

## Контекст

`TZ_DEVELOPER.md` раздел 5.2 перечисляет 41 разрешение, но матрица в 5.3 содержит только **9 строк-примеров**.
Сидер обязан выдать каждое разрешение роли, поэтому нужно решение для остальных 32.

## Решение

Полная матрица (роли `user`, `moderator`, `admin`; роль `guest` в БД не хранится — ADR-0002).

### `user` — 25 разрешений

```
posts.view, posts.create, posts.update, posts.vote, posts.favorite, posts.flag,
comments.create, comments.delete,
tags.view, tags.alias.manage, tags.implication.manage,
artists.view,
pools.view, pools.create, pools.update, pools.delete,
notes.create, notes.update, notes.delete,
dmails.view, dmails.create,
forum.view, forum.create,
jobs.view, jobs.cancel
```

### `moderator` — 38 разрешений (всё из `user` + 13)

```
posts.delete, comments.moderate, tags.manage, tags.alias.approve, tags.implication.approve,
artists.manage, notes.moderate, forum.moderate,
users.view, users.ban,
moderation.view.queue, moderation.resolve,
jobs.retry
```

### `admin` — все 41 (всё из `moderator` + 3)

```
users.role.update, analytics.view, settings.update
```

### `guest` — 5 view-разрешений (проверяются гейтами, не ролью)

```
posts.view, tags.view, artists.view, pools.view, forum.view
```

Реализуются `Gate::define` в `App\Providers\AuthServiceProvider`: гость допускается, авторизованный — только
если разрешение выдано его роли (правило `ADR-0013`: гость только читает).

## Обоснование «неочевидных» строк

- `tags.alias.manage` / `tags.implication.manage` — предложение алиаса/импликации (`is_pending`), доступно
  пользователям; `*.approve` — модераторам (5.3 подтверждает: `tags.alias.approve` — `moderator`+).
- `tags.manage` (переименование/слияние тегов), `artists.manage`, `comments.moderate`, `forum.moderate`,
  `notes.moderate` — модераторские операции.
- `pools.update` / `pools.delete` — владелец пула или модератор (владение проверяется Policy на Фазе 3+).
- `jobs.cancel` — отмена своей задачи; `jobs.retry` — модератор/админ.
- `settings.update` — настройки сайта (не пользователя), только `admin` (5.3).

## Последствия

- Сидер `database/seeders/RoleAndPermissionSeeder.php` — исполняемая версия этой матрицы (константы
  `USER_PERMISSIONS`, `MODERATOR_PERMISSIONS`, `ADMIN_PERMISSIONS`, `GUEST_PERMISSIONS`).
- Изменение матрицы = правка этого ADR + констант сидера + теста `tests/Feature/Auth/RbacTest.php` в одном коммите.
