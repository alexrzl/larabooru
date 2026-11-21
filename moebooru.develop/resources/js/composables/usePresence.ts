import { onDestroy } from 'svelte';
import { writable, type Readable } from 'svelte/store';
import { getEcho } from '@/lib/echo';
import { channels } from '@/types/events';

export type PresenceMember = {
    id: number;
    name: string;
};

/**
 * Счётчик онлайна (TZ_DEVELOPER.md 6: presence-канал `presence.online`).
 *
 * ```svelte
 * const { count } = usePresence();
 * <span>{$count} онлайн</span>
 * ```
 *
 * Вызывать в `<script>` компонента (нужен авторизованный пользователь —
 * presence-канал закрыт для гостей). Без Echo стор остаётся нулевым.
 */
export function usePresence(channel: string = channels.online): {
    count: Readable<number>;
    members: Readable<PresenceMember[]>;
} {
    const count = writable(0);
    const members = writable<PresenceMember[]>([]);

    const echo = getEcho();

    if (echo !== null) {
        echo.join(channel)
            .here((users: PresenceMember[]) => {
                members.set(users);
                count.set(users.length);
            })
            .joining((user: PresenceMember) => {
                members.update((list) => [...list, user]);
                count.update((value) => value + 1);
            })
            .leaving((user: PresenceMember) => {
                members.update((list) =>
                    list.filter((member) => member.id !== user.id),
                );
                count.update((value) => Math.max(0, value - 1));
            });
    }

    onDestroy(() => {
        echo?.leave(channel);
    });

    return {
        count: { subscribe: count.subscribe },
        members: { subscribe: members.subscribe },
    };
}
