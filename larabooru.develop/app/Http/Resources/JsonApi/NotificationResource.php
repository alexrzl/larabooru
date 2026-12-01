<?php

namespace App\Http\Resources\JsonApi;

use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Уведомление пользователю — Inertia-страница `notifications/Index` (волна 7).
 *
 * Источник — таблица `notifications`; форма повторяет shared-prop `notifications`
 * (`HandleInertiaRequests`): `id`, `data`, `read_at`, `created_at`. Тип уведомления
 * живёт внутри `data.type` (`comment_reply`/`forum_reply`) — отдельного атрибута
 * нет, чтобы не путать его с JSON:API-типом ресурса (`notifications`).
 *
 * `id` — UUID Laravel, а не ULID: публичных ссылок на уведомление нет.
 */
final class NotificationResource extends JsonApiResource
{
    public function type(): string
    {
        return 'notifications';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DatabaseNotification $notification */
        $notification = $this->resource;

        /** @var array<string, mixed> $payload */
        $payload = $notification->data;

        return [
            'id' => (string) $notification->id,
            'data' => $payload,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
