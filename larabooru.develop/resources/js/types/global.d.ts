import type Echo from 'laravel-echo';
import type { Auth, FlashMessages } from '@/types/auth';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(
            pattern: string,
            options?: { eager?: boolean },
        ) => Record<string, T>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            version: string;
            auth: Auth;
            flash: FlashMessages;
            sidebarOpen: boolean;
            locale: string;
            translations: Record<string, string>;
            [key: string]: unknown;
        };
    }
}

declare global {
    /**
     * Клиентский конфиг Reverb: сервер кладёт его в `<meta name="reverb-config">`
     * при рендере `app.blade.php` (D9 ревью 2026-11-28). `null` — real-time
     * не настроен; `host`/`port`/`scheme` = null — тот же origin, что у страницы.
     */
    interface ReverbRuntimeConfig {
        key: string;
        host: string | null;
        port: number | null;
        scheme: 'http' | 'https' | null;
    }

    interface Window {
        /** Laravel Echo: создаётся в `app.ts`; `null`, если Reverb не настроен. */
        Echo?: Echo<'reverb'> | null;
    }
}
