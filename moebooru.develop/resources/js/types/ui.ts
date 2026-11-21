export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

/**
 * Цветовые схемы интерфейса (ADR-0022). `default` — нейтральная схема
 * starter kit (`:root` / `.dark`), остальные — популярные палитры из
 * `resources/css/app.css`; у каждой есть дневной и ночной вариант.
 */
export type ColorScheme =
    | 'default'
    | 'nord'
    | 'dracula'
    | 'solarized'
    | 'gruvbox'
    | 'catppuccin'
    | 'tokyo-night'
    | 'rose-pine';

export const COLOR_SCHEMES: ColorScheme[] = [
    'default',
    'nord',
    'dracula',
    'solarized',
    'gruvbox',
    'catppuccin',
    'tokyo-night',
    'rose-pine',
];

export function isColorScheme(value: unknown): value is ColorScheme {
    return (
        typeof value === 'string' && (COLOR_SCHEMES as string[]).includes(value)
    );
}

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};
