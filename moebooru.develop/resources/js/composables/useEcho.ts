import { onDestroy } from 'svelte';
import { getEcho } from '@/lib/echo';
import type { BroadcastEventMap, BroadcastEventName } from '@/types/events';

/** Тип канала: публичный (`Echo.channel`), приватный (`Echo.private`), presence (`Echo.join`). */
export type ChannelKind = 'public' | 'private' | 'presence';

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

    if (kind === 'private') {
        echo.private(channel).listen(name, handler);
    } else if (kind === 'presence') {
        echo.join(channel).listen(name, handler);
    } else {
        echo.channel(channel).listen(name, handler);
    }

    return () => {
        if (kind === 'public') {
            echo.leaveChannel(channel);
        } else {
            echo.leave(channel);
        }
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
