import { createInertiaApp } from '@inertiajs/svelte';
import AppLayout from '@/layouts/AppLayout.svelte';
import AuthLayout from '@/layouts/AuthLayout.svelte';
import SettingsLayout from '@/layouts/settings/Layout.svelte';
import { initializeFlashToast } from '@/lib/flash-toast';
import { initializeTheme } from '@/lib/theme.svelte';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Sentry (docs/dev-phase-01.md 1.4.1): SDK подключается ТОЛЬКО при заданном DSN.
// Ленивый импорт важен: статический `import '@sentry/svelte'` тянет инструментацию
// (PerformanceObserver) даже без инициализации и роняет консоль на F5/навигации.
const sentryDsn = import.meta.env.VITE_SENTRY_DSN;

if (typeof sentryDsn === 'string' && sentryDsn !== '') {
    void import('@sentry/svelte').then((Sentry) => {
        Sentry.init({
            dsn: sentryDsn,
            environment: String(import.meta.env.MODE),
            tracesSampleRate: Number(
                import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE ?? 0,
            ),
        });
    });
}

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
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the page props and Inertia flash events...
initializeFlashToast();
