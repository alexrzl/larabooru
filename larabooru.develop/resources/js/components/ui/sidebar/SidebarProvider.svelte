<script lang="ts">
    import type { Snippet } from 'svelte';
    import { onMount, setContext } from 'svelte';
    import { cn } from '@/lib/utils';
    import { TooltipProvider } from '@/components/ui/tooltip';
    import {
        SIDEBAR_CONTEXT,
        SIDEBAR_COOKIE_MAX_AGE,
        SIDEBAR_COOKIE_NAME,
        SIDEBAR_KEYBOARD_SHORTCUT,
        SIDEBAR_WIDTH,
        SIDEBAR_WIDTH_ICON,
        type SidebarContext,
    } from './context';

    let {
        defaultOpen = true,
        class: className = '',
        children,
    }: {
        defaultOpen?: boolean;
        class?: string;
        children?: Snippet;
    } = $props();

    const initialOpen = (): boolean => {
        if (typeof document === 'undefined') return defaultOpen;
        const hasCookie = document.cookie.includes(`${SIDEBAR_COOKIE_NAME}=false`);
        return hasCookie ? false : defaultOpen;
    };

    // F8 (волна 4): состояние — руны, а не writable-сторы. Наружу контекст
    // отдаёт функции-геттеры: чтение внутри шаблона остаётся реактивным,
    // а подписки `$open`/`$isMobile` в компонентах больше не нужны.
    let open = $state(initialOpen());
    let openMobile = $state(false);
    let mobile = $state(false);

    // Имя `state` занято rune-ом `$state`, поэтому локальная переменная —
    // `sidebarState`, наружу отдаём геттер с прежним именем.
    const sidebarState = $derived<'expanded' | 'collapsed'>(
        open ? 'expanded' : 'collapsed',
    );

    const setOpen = (value: boolean): void => {
        open = value;

        if (typeof document !== 'undefined') {
            // Н10 пост-ревью 2026-11-23: cookie писался без SameSite/Secure.
            const secure =
                window.location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = `${SIDEBAR_COOKIE_NAME}=${value}; path=/; max-age=${SIDEBAR_COOKIE_MAX_AGE}; SameSite=Lax${secure}`;
        }
    };

    const setOpenMobile = (value: boolean): void => {
        openMobile = value;
    };

    const toggleSidebar = (): void => {
        if (mobile) {
            setOpenMobile(!openMobile);
        } else {
            setOpen(!open);
        }
    };

    onMount(() => {
        // Строго < md (767.98px): на ровно 768px стационарный сайдбар уже видим
        // (`md:block`), и мобильная шторка не должна существовать одновременно
        // с ним (SPEC адаптивной вёрстки, §5.1).
        const media = window.matchMedia('(max-width: 767.98px)');
        const update = (): void => {
            mobile = media.matches;
        };

        update();
        media.addEventListener('change', update);

        const handler = (event: KeyboardEvent): void => {
            if (
                event.key === SIDEBAR_KEYBOARD_SHORTCUT &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();
                toggleSidebar();
            }
        };

        window.addEventListener('keydown', handler);

        return () => {
            media.removeEventListener('change', update);
            window.removeEventListener('keydown', handler);
        };
    });

    const context: SidebarContext = {
        state: () => sidebarState,
        open: () => open,
        setOpen,
        isMobile: () => mobile,
        openMobile: () => openMobile,
        setOpenMobile,
        toggleSidebar,
    };

    setContext(SIDEBAR_CONTEXT, context);
</script>

<TooltipProvider>
    <div
        data-slot="sidebar-wrapper"
        style={`--sidebar-width: ${SIDEBAR_WIDTH}; --sidebar-width-icon: ${SIDEBAR_WIDTH_ICON};`}
        class={cn(
            'group/sidebar-wrapper has-data-[variant=inset]:bg-sidebar flex min-h-svh w-full',
            className,
        )}
    >
        {@render children?.()}
    </div>
</TooltipProvider>
