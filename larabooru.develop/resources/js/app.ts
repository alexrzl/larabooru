import { createInertiaApp, router } from '@inertiajs/svelte';
import AppLayout from '@/layouts/AppLayout.svelte';
import AuthLayout from '@/layouts/AuthLayout.svelte';
import SettingsLayout from '@/layouts/settings/Layout.svelte';
import { initializeFlashToast } from '@/lib/flash-toast';
import { createEcho } from '@/lib/echo';
import { initializeTheme } from '@/lib/theme.svelte';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Sentry на клиенте (docs/dev-phase-01.md 1.4.1).
//
// SDK намеренно НЕ импортируется: пока нет DSN, его инструментация
// (PerformanceObserver/web-vitals в @sentry/browser-utils) грузится даже без
// инициализации и падает в консоли при SPA-навигации:
// "Cannot read properties of undefined (reading 'startTime')".
//
// Когда появится VITE_SENTRY_DSN (staging/prod) — раскомментировать блок ниже.
// VITE_SENTRY_DSN: import.meta.env.VITE_SENTRY_DSN
//
// const sentryDsn = import.meta.env.VITE_SENTRY_DSN;
//
// if (typeof sentryDsn === 'string' && sentryDsn !== '') {
//     void import('@sentry/svelte').then((Sentry) => {
//         Sentry.init({
//             dsn: sentryDsn,
//             environment: String(import.meta.env.MODE),
//             tracesSampleRate: Number(
//                 import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE ?? 0,
//             ),
//         });
//     });
// }

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        // Тёмная тема: серый `#4B5563` сливался с фоном, индикатор был незаметен.
        // Цвет — из темы (coral/палитры, ADR-0022), плюс спиннер в правом верхнем углу.
        color: 'var(--primary)',
        showSpinner: true,
    },
});

// Laravel Echo (Reverb) — real-time-подписки (TZ_DEVELOPER.md 6, ADR-0003).
// Конфиг приходит с сервера (мета-тег `reverb-config`); без него `createEcho()`
// вернёт null: приложение работает, просто без живых обновлений.
window.Echo = createEcho();

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the page props and Inertia flash events...
initializeFlashToast();

/**
 * A11y (волна 19, WCAG 3.3.1): после ответа 422 фокус — на первое поле
 * с ошибкой. Inertia сам этого не делает, без фокуса скринридер не узнает,
 * что форма вернулась с ошибками. Ждём два кадра: событие `error` приходит
 * с ошибками, props/DOM обновляются после него.
 */
router.on('error', (errors) => {
    const fields = Object.keys(errors ?? {});

    if (fields.length === 0) {
        return;
    }

    const field = fields[0];

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            const element = document.querySelector<HTMLElement>(
                `[name="${CSS.escape(field)}"], #${CSS.escape(field)}`,
            );

            if (element === null) {
                return;
            }

            element.setAttribute('aria-invalid', 'true');

            const errorId = `${field}-error`;

            if (document.getElementById(errorId) !== null) {
                element.setAttribute('aria-describedby', errorId);
            }

            element.focus();
        });
    });
});
