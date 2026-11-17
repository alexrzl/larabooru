<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast-каналы (TZ_DEVELOPER.md 6, ADR-0003, ADR-0021)
|--------------------------------------------------------------------------
|
| Авторизация нужна только private- и presence-каналам. Публичные
| `post.{postUlid}` и `forum.topic.{topicUlid}` callback'а не требуют: клиент
| подписывается на них без обращения к `/broadcasting/auth`, а приватность
| данных обеспечивает правило ADR-0021 — для `private`-постов broadcast
| не отправляется вовсе.
|
| Регистрируются БАЗОВЫЕ имена без префиксов, как требует Laravel: `online`
| (в разделе 6 — `presence.online`), `user.{userId}` (не `private-user.…`).
| Клиент: `Echo.join('online')` → протокольное имя `presence-online`;
| `Echo.private('user.{id}')` → `private-user.{id}`.
|
| Роли проверяются через spatie (ADR-0002, ADR-0018):
|   moderation.queue — moderator|admin, admin.dashboard — admin.
|
*/

Broadcast::channel('online', function (User $user): array {
    return ['id' => $user->id, 'name' => $user->name];
});

Broadcast::channel('user.{userId}', function (User $user, string $userId): bool {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('user.{userId}.jobs', function (User $user, string $userId): bool {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('moderation.queue', function (User $user): bool {
    return $user->hasAnyRole(['moderator', 'admin']);
});

Broadcast::channel('admin.dashboard', function (User $user): bool {
    return $user->hasRole('admin');
});
