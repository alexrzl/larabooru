import { writable, type Writable } from 'svelte/store';
import { toast } from 'svelte-sonner';
import { translate } from '@/stores/locale';
import type { DmailReceivedPayload } from '@/types/events';

/**
 * Уведомления в реальном времени (TZ_DEVELOPER.md 6, ADR-0021).
 *
 * Счётчик непрочитанных DMail + тост «новое сообщение». Подписку на канал
 * `user.{id}` заводит layout (см. `AppLayout.svelte`): стор остаётся
 * состоянием, а транспорт — в `useEcho()`.
 */
export const dmailCount: Writable<number> = writable(0);

/** Новое письмо: инкремент счётчика + тост (текст — только через `$t`). */
export function pushDmail(payload: DmailReceivedPayload): void {
    dmailCount.update((count) => count + 1);

    toast.info(translate('common.dmail_received', { name: payload.from.name }));
}

/** Пользователь прочитал почту (страница DMail — AI-Фаза 7). */
export function resetDmailCount(): void {
    dmailCount.set(0);
}
