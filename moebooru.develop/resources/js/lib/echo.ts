import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Инициализация Laravel Echo для Reverb (TZ_DEVELOPER.md 6, ADR-0003).
 *
 * Reverb говорит на протоколе Pusher, поэтому клиент — `pusher-js` с `wsHost`
 * и портами из `VITE_REVERB_*` (`.env.example`). Настройка самого сервера
 * Reverb (Docker, nginx `/app/*`, TLS, Redis pub/sub) — Фаза 5.5 разработчика.
 *
 * Без `VITE_REVERB_APP_KEY` (CI, пустой `.env`) Echo не создаётся: страницы
 * не должны падать из-за отсутствия real-time, как и при выключенном Sentry.
 */
export function createEcho(): Echo<'reverb'> | null {
    const key = import.meta.env.VITE_REVERB_APP_KEY;

    if (typeof key !== 'string' || key === '') {
        return null;
    }

    const scheme = String(import.meta.env.VITE_REVERB_SCHEME ?? 'https');
    const port = Number(
        import.meta.env.VITE_REVERB_PORT ?? (scheme === 'https' ? 443 : 80),
    );

    (window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher;

    return new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: String(
            import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
        ),
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}

/** Текущий экземпляр Echo (`window.Echo`) или `null`, если Reverb не настроен. */
export function getEcho(): Echo<'reverb'> | null {
    return window.Echo ?? null;
}
