import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Клиентский конфиг из `<meta name="reverb-config">` (см. `app.blade.php`).
 * Мета-тег выбран вместо inline-скрипта: CSP `script-src 'self'` запрещает
 * встроенные скрипты, и такой скрипт в prod не выполнился бы.
 */
function readRuntimeConfig(): ReverbRuntimeConfig | null {
    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="reverb-config"]',
    );

    if (meta === null || meta.content === '') {
        return null;
    }

    try {
        return JSON.parse(meta.content) as ReverbRuntimeConfig | null;
    } catch {
        return null;
    }
}

/**
 * Инициализация Laravel Echo для Reverb (TZ_DEVELOPER.md 6, ADR-0003).
 *
 * Reverb говорит на протоколе Pusher, поэтому клиент — `pusher-js` с `wsHost`
 * и портами. Конфиг приходит с сервера в `<meta name="reverb-config">` и
 * **не запекается в бандл** (D9 ревью 2026-11-28): стадия `assets` собирает
 * образ из `.env.example`, и `VITE_REVERB_*` давали prod-бандлу dev-ключ и
 * `ws://localhost:8080`. Теперь один образ годится для всех окружений.
 *
 * Если `host`/`port`/`scheme` не заданы, клиент подключается к тому же origin,
 * что и страница: nginx проксирует `/app/` в Reverb. Отдельный WS-сервер
 * задаётся через `REVERB_PUBLIC_HOST/PORT/SCHEME` (см. `config/reverb.php`).
 *
 * Без ключа (CI, пустой `.env`) Echo не создаётся: страницы не должны падать
 * из-за отсутствия real-time, как и при выключенном Sentry.
 */
export function createEcho(): Echo<'reverb'> | null {
    const runtime = readRuntimeConfig();
    const key = runtime?.key;

    if (typeof key !== 'string' || key === '') {
        return null;
    }

    const secure = window.location.protocol === 'https:';
    const scheme = runtime?.scheme ?? (secure ? 'https' : 'http');
    const host = runtime?.host ?? window.location.hostname;

    const port =
        runtime?.port ??
        (window.location.port !== ''
            ? Number(window.location.port)
            : scheme === 'https'
              ? 443
              : 80);

    (window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher;

    return new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: host,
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
