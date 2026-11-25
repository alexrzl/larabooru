import {
    isColorScheme,
    type Appearance,
    type ColorScheme,
    type ResolvedAppearance,
} from '@/types';

export type { Appearance, ColorScheme, ResolvedAppearance };

export type ThemeState = {
    appearance: {
        value: Appearance;
    };
    scheme: {
        value: ColorScheme;
    };
    resolvedAppearance: () => ResolvedAppearance;
    updateAppearance: (value: Appearance) => void;
    updateColorScheme: (value: ColorScheme) => void;
};

const appearance = $state<{ value: Appearance }>({ value: 'system' });
const scheme = $state<{ value: ColorScheme }>({ value: 'default' });

/** Ключи хранения: `appearance` — день/ночь, `color-scheme` — палитра (ADR-0022). */
const APPEARANCE_KEY = 'appearance';
const SCHEME_KEY = 'color-scheme';
const SCHEME_COOKIE = 'color_scheme';

let themeChangeMediaQuery: MediaQueryList | null = null;

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const isDarkMode = (value: Appearance): boolean => {
    return value === 'dark' || (value === 'system' && prefersDark());
};

const getResolvedAppearance = (): ResolvedAppearance => {
    return isDarkMode(appearance.value) ? 'dark' : 'light';
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    // Н10 пост-ревью 2026-11-23: без `Secure` cookie темы уходила и по http.
    const secure =
        typeof window !== 'undefined' && window.location.protocol === 'https:'
            ? '; Secure'
            : '';
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax${secure}`;
};

const applyTheme = (value: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(value);
    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return 'system';
    }

    const stored = localStorage.getItem(APPEARANCE_KEY);

    return stored === 'light' || stored === 'dark' || stored === 'system'
        ? stored
        : 'system';
};

/**
 * Палитра применяется атрибутом `data-theme` на `<html>`: блоки токенов
 * `[data-theme='…']` / `.dark[data-theme='…']` — в `resources/css/app.css`.
 */
const applyColorScheme = (value: ColorScheme): void => {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.theme = value;
};

const getStoredColorScheme = (): ColorScheme => {
    if (typeof window === 'undefined') {
        return 'default';
    }

    const stored = localStorage.getItem(SCHEME_KEY);

    return isColorScheme(stored) ? stored : 'default';
};

const handleSystemThemeChange = (): void => {
    applyTheme(appearance.value);
};

const detachThemeChangeListener = (): void => {
    if (!themeChangeMediaQuery) {
        return;
    }

    themeChangeMediaQuery.removeEventListener(
        'change',
        handleSystemThemeChange,
    );
    themeChangeMediaQuery = null;
};

export function initializeTheme(): () => void {
    if (typeof window === 'undefined') {
        return () => {};
    }

    if (!localStorage.getItem(APPEARANCE_KEY)) {
        localStorage.setItem(APPEARANCE_KEY, 'system');
        setCookie(APPEARANCE_KEY, 'system');
    }

    if (!localStorage.getItem(SCHEME_KEY)) {
        localStorage.setItem(SCHEME_KEY, 'default');
        setCookie(SCHEME_COOKIE, 'default');
    }

    appearance.value = getStoredAppearance();
    applyTheme(appearance.value);

    scheme.value = getStoredColorScheme();
    applyColorScheme(scheme.value);

    detachThemeChangeListener();
    themeChangeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    themeChangeMediaQuery.addEventListener('change', handleSystemThemeChange);

    return detachThemeChangeListener;
}

export function updateAppearance(value: Appearance): void {
    appearance.value = value;

    if (typeof window !== 'undefined') {
        localStorage.setItem(APPEARANCE_KEY, value);
    }

    setCookie(APPEARANCE_KEY, value);
    applyTheme(value);
}

/** Смена цветовой схемы: localStorage + cookie (для Blade) + `data-theme`. */
export function updateColorScheme(value: ColorScheme): void {
    scheme.value = value;

    if (typeof window !== 'undefined') {
        localStorage.setItem(SCHEME_KEY, value);
    }

    setCookie(SCHEME_COOKIE, value);
    applyColorScheme(value);
}

export function themeState(): ThemeState {
    return {
        appearance,
        scheme,
        resolvedAppearance: getResolvedAppearance,
        updateAppearance,
        updateColorScheme,
    };
}
