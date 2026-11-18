<?php

namespace App\Events\Concerns;

/**
 * Короткое имя broadcast-события (TZ_DEVELOPER.md 6, ADR-0021).
 *
 * Без `broadcastAs()` Laravel отправляет событие под полным именем класса
 * (`App\Events\PostStatusChanged`), и клиент обязан слушать именно его.
 * Мы фиксируем короткое имя (`PostStatusChanged`) — оно же используется
 * в `resources/js/types/events.ts` и в `useEcho()`.
 *
 * Поймано живой проверкой 2026-11-18: подписчик получал
 * `App\Events\PostStatusChanged` и не реагировал на `.PostStatusChanged`.
 */
trait BroadcastsAsShortName
{
    public function broadcastAs(): string
    {
        return class_basename($this);
    }
}
