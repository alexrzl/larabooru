import { onDestroy } from 'svelte';
import { getEcho } from '@/lib/echo';
import type { BroadcastEventMap, BroadcastEventName } from '@/types/events';

/** Тип канала: публичный (`Echo.channel`), приватный (`Echo.private`), presence (`Echo.join`). */
export type ChannelKind = 'public' | 'private' | 'presence';

type ChannelSubscription = {
    /** Сколько активных подписок (событий) на этот канал. */
    count: number;
    /** Полное имя канала (`private-user.1`) для `leaveChannel`. */
    name: string;
};

/**
 * Подписки на каналы Echo с подсчётом ссылок.
 *
 * `echo.leave()`/`leaveChannel()` снимают канал целиком — вместе со всеми
 * слушателями. Из-за этого уход со страницы `/dmails` убивал `DmailReceived`
 * у `AppLayout` и `NotificationBell` (все были на `private-user.{id}`).
 * Поэтому канал освобождается только когда ушёл последний подписчик;
 * остальные отписываются точечно через `stopListening(event, handler)`.
 */
const subscriptions = new Map<string, ChannelSubscription>();

/** Полное имя канала в терминах Echo (`private-…`, `presence-…`). */
function channelName(kind: ChannelKind, channel: string): string {
    if (kind === 'private') {
        return `private-${channel}`;
    }

    if (kind === 'presence') {
        return `presence-${channel}`;
    }

    return channel;
}

/** Ключ счётчика: вид канала важен (публичный `user.1` ≠ приватный `user.1`). */
function subscriptionKey(kind: ChannelKind, channel: string): string {
    return `${kind}:${channel}`;
}

/**
 * Подписка на broadcast-событие без привязки к жизненному циклу компонента
 * (TZ_DEVELOPER.md 6, ADR-0021). Возвращает функцию отписки — её удобно
 * возвращать из `$effect`, чтобы подписка пересоздавалась при смене данных.
 *
 * Если Reverb не сконфигурирован (`VITE_REVERB_APP_KEY` пуст), возвращается
 * пустая отписка: страницы не должны падать без real-time.
 */
export function subscribeEcho<K extends BroadcastEventName>(
    kind: ChannelKind,
    channel: string,
    event: K,
    handler: (payload: BroadcastEventMap[K]) => void,
): () => void {
    const echo = getEcho();

    if (echo === null) {
        return () => {};
    }

    // Имя события = basename класса PHP: `.DmailReceived`.
    const name = `.${event}`;
    const key = subscriptionKey(kind, channel);

    const instance =
        kind === 'private'
            ? echo.private(channel)
            : kind === 'presence'
              ? echo.join(channel)
              : echo.channel(channel);

    instance.listen(name, handler);

    const current = subscriptions.get(key);

    if (current === undefined) {
        subscriptions.set(key, {
            count: 1,
            name: channelName(kind, channel),
        });
    } else {
        current.count += 1;
    }

    let stopped = false;

    return () => {
        // Отписка должна быть идемпотентной: `$effect` может вызвать teardown
        // дважды, а двойной декремент сломал бы счётчик.
        if (stopped) {
            return;
        }

        stopped = true;
        instance.stopListening(name, handler);

        const subscription = subscriptions.get(key);

        if (subscription === undefined) {
            return;
        }

        subscription.count -= 1;

        if (subscription.count > 0) {
            return;
        }

        subscriptions.delete(key);
        // Последний подписчик ушёл — освобождаем канал целиком.
        echo.leaveChannel(subscription.name);
    };
}

/**
 * Подписка с автоотпиской: вызывать в `<script>` компонента (на этапе
 * инициализации), тогда `onDestroy` отпишет канал при уходе со страницы.
 *
 * ```svelte
 * useEcho('private', channels.user(user.id), 'DmailReceived', (payload) => {
 *     console.log(payload.from.name);
 * });
 * ```
 */
export function useEcho<K extends BroadcastEventName>(
    kind: ChannelKind,
    channel: string,
    event: K,
    handler: (payload: BroadcastEventMap[K]) => void,
): void {
    onDestroy(subscribeEcho(kind, channel, event, handler));
}
