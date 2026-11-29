<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { cubicOut } from 'svelte/easing';
    import { fade, fly } from 'svelte/transition';
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import {
        SIDEBAR_CONTEXT,
        SIDEBAR_WIDTH_MOBILE,
        type SidebarContext,
    } from './context';

    let {
        side = 'left',
        variant = 'sidebar',
        collapsible = 'offcanvas',
        class: className = '',
        children,
    }: {
        side?: 'left' | 'right';
        variant?: 'sidebar' | 'floating' | 'inset';
        collapsible?: 'offcanvas' | 'icon' | 'none';
        class?: string;
        children?: Snippet;
    } = $props();

    const {
        isMobile,
        state: sidebarState,
        openMobile,
        setOpenMobile,
    } = getContext<SidebarContext>(SIDEBAR_CONTEXT);
    const sidebarCollapsed = (): boolean => sidebarState() === 'collapsed';

    let panel = $state<HTMLDivElement | null>(null);
    let reduceMotion = $state(false);

    const FOCUSABLE =
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    /**
     * Мобильная панель — модальный диалог (V15):
     * `role="dialog"`/`aria-modal`, Escape, фокус-ловушка, блокировка скролла
     * страницы и возврат фокуса на кнопку-триггер после закрытия.
     */
    $effect(() => {
        if (!isMobile() || !openMobile()) {
            return;
        }

        reduceMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        const previouslyFocused =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        const previousOverflow = document.body.style.overflow;

        document.body.style.overflow = 'hidden';

        // Панель рендерится в этом же тике — фокусируем после отрисовки.
        const timer = setTimeout(() => {
            panel?.querySelector<HTMLElement>(FOCUSABLE)?.focus();
        }, 0);

        return () => {
            clearTimeout(timer);
            document.body.style.overflow = previousOverflow;
            previouslyFocused?.focus?.();
        };
    });

    /** Escape закрывает панель, Tab не выходит за её пределы. */
    function onWindowKeydown(event: KeyboardEvent): void {
        if (!(openMobile() && isMobile())) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            setOpenMobile(false);

            return;
        }

        if (event.key !== 'Tab' || panel === null) {
            return;
        }

        const items: HTMLElement[] = Array.from(
            panel.querySelectorAll<HTMLElement>(FOCUSABLE),
        ).filter((item) => item.offsetParent !== null);

        if (items.length === 0) {
            return;
        }

        const first = items[0];
        const last = items[items.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first?.focus();
        }
    }
</script>

<svelte:window onkeydown={onWindowKeydown} />

{#if collapsible === 'none'}
    <div
        data-slot="sidebar"
        class={cn(
            'bg-sidebar text-sidebar-foreground flex h-full w-(--sidebar-width) flex-col',
            className,
        )}
    >
        {@render children?.()}
    </div>
{:else if isMobile()}
    {#if openMobile()}
        <div class="fixed inset-0 z-50">
            <button
                type="button"
                class="fixed inset-0 bg-black/50"
                tabindex="-1"
                aria-hidden="true"
                onclick={() => setOpenMobile(false)}
                transition:fade={{ duration: reduceMotion ? 0 : 200 }}
            ></button>
            <div
                bind:this={panel}
                data-sidebar="sidebar"
                data-slot="sidebar"
                data-mobile="true"
                role="dialog"
                aria-modal="true"
                aria-label={$t('common.navigation')}
                class={cn(
                    'bg-sidebar text-sidebar-foreground fixed inset-y-0 h-svh w-(--sidebar-width) p-0',
                    side === 'left' ? 'border-r' : 'border-l',
                    side === 'left' ? 'left-0' : 'right-0',
                    className,
                )}
                style={`--sidebar-width: ${SIDEBAR_WIDTH_MOBILE};`}
                transition:fly={{
                    x: side === 'left' ? -320 : 320,
                    duration: reduceMotion ? 0 : 300,
                    opacity: 1,
                    easing: cubicOut,
                }}
            >
                <div class="flex h-full w-full flex-col">
                    {@render children?.()}
                </div>
            </div>
        </div>
    {/if}
{:else}
    <div
        class="group peer text-sidebar-foreground hidden md:block"
        data-slot="sidebar"
        data-state={sidebarState()}
        data-collapsible={sidebarCollapsed() ? collapsible : ''}
        data-variant={variant}
        data-side={side}
    >
        <div
            class={cn(
                'relative w-(--sidebar-width) bg-transparent transition-[width] motion-reduce:transition-none duration-200 ease-linear',
                'group-data-[collapsible=offcanvas]:w-0',
                'group-data-[side=right]:rotate-180',
                variant === 'floating' || variant === 'inset'
                    ? 'group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+(--spacing(4)))]'
                    : 'group-data-[collapsible=icon]:w-(--sidebar-width-icon)',
            )}
        ></div>
        <div
            class={cn(
                'fixed inset-y-0 z-10 hidden h-svh w-(--sidebar-width) transition-[left,right,width] motion-reduce:transition-none duration-200 ease-linear md:flex',
                side === 'left'
                    ? 'left-0 group-data-[collapsible=offcanvas]:left-[calc(var(--sidebar-width)*-1)]'
                    : 'right-0 group-data-[collapsible=offcanvas]:right-[calc(var(--sidebar-width)*-1)]',
                variant === 'floating' || variant === 'inset'
                    ? 'p-2 group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+(--spacing(4))+2px)]'
                    : 'group-data-[collapsible=icon]:w-(--sidebar-width-icon) group-data-[side=left]:border-r group-data-[side=right]:border-l',
                className,
            )}
        >
            <div
                data-sidebar="sidebar"
                class="bg-sidebar group-data-[variant=floating]:border-sidebar-border flex h-full w-full flex-col group-data-[variant=floating]:rounded-lg group-data-[variant=floating]:border group-data-[variant=floating]:shadow-sm"
            >
                {@render children?.()}
            </div>
        </div>
    </div>
{/if}
