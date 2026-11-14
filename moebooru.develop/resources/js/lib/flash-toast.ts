import { router } from '@inertiajs/svelte';
import { toast } from 'svelte-sonner';
import type { FlashMessages } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

function showFlash(messages?: FlashMessages): void {
    if (!messages) {
        return;
    }

    if (messages.success) {
        toast.success(messages.success);
    }

    if (messages.error) {
        toast.error(messages.error);
    }

    if (messages.info) {
        toast.info(messages.info);
    }
}

/**
 * Тосты из глобальных props `flash` (TZ_DEVELOPER.md 10.2: success/error/info)
 * и из flash-событий Inertia (`Inertia::flash('toast', ...)` — механизм starter kit).
 */
export function initializeFlashToast(): void {
    router.on('success', (event) => {
        showFlash(event.detail.page.props.flash);
    });

    router.on('flash', (event) => {
        const data = (event as CustomEvent).detail?.flash?.toast as
            | FlashToast
            | undefined;

        if (data) {
            toast[data.type](data.message);
        }
    });
}
