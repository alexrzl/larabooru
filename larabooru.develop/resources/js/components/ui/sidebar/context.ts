export type SidebarContext = {
    /** 'expanded' | 'collapsed' — вычисляется из `open`. */
    state: () => 'expanded' | 'collapsed';
    open: () => boolean;
    setOpen: (value: boolean) => void;
    isMobile: () => boolean;
    openMobile: () => boolean;
    setOpenMobile: (value: boolean) => void;
    toggleSidebar: () => void;
};

export const SIDEBAR_COOKIE_NAME = 'sidebar_state';
export const SIDEBAR_COOKIE_MAX_AGE = 60 * 60 * 24 * 7;
// 17rem: тегам в сайдбаре нужно место под название и счётчик постов; 16rem
// обрезал счётчик на узких экранах (фикс 2026-11-29).
export const SIDEBAR_WIDTH = '17rem';
// Мобильная шторка не должна быть шире вьюпорта: при 272 px панель 18rem
// (288 px) уезжала за экран, счётчики тегов обрезались и появлялся
// горизонтальный скролл. `100vw - 1rem` оставляет видимую полосу оверлея.
export const SIDEBAR_WIDTH_MOBILE = 'min(19rem, calc(100vw - 1rem))';
export const SIDEBAR_WIDTH_ICON = '3rem';
export const SIDEBAR_KEYBOARD_SHORTCUT = 'b';

export const SIDEBAR_CONTEXT = Symbol('sidebar');
