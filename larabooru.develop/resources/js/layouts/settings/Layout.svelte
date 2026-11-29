<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Separator } from '@/components/ui/separator';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import { toUrl } from '@/lib/utils';
    import { edit as editAppearance } from '@/routes/appearance';
    import { edit as editProfile } from '@/routes/profile';
    import { edit as editSecurity } from '@/routes/security';
    import { t } from '@/stores/locale';
    import type { NavItem } from '@/types';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const sidebarNavItems = $derived.by((): NavItem[] => [
        { title: $t('common.profile'), href: editProfile() },
        { title: $t('auth.security'), href: editSecurity() },
        { title: $t('auth.appearance'), href: editAppearance() },
    ]);

    const url = currentUrlState();
</script>

<!-- Отступы и ширина приходят из общего контейнера `AppLayout` (см. его комментарий). -->
<div>
    <!--
        Заголовок первого уровня — здесь, а не в страницах (V1/§3.7): раньше
        `Heading` рендерил `h2` раньше, чем страница выводила свой `sr-only h1`,
        и документ начинался со второго уровня.
    -->
    <h1 class="sr-only">{$t('auth.settings_title')}</h1>

    <Heading
        title={$t('auth.settings_title')}
        description={$t('auth.settings_description')}
    />

    <div class="flex flex-col lg:flex-row lg:space-x-12">
        <aside class="w-full max-w-xl lg:w-48">
            <nav
                class="flex flex-col space-y-1 space-x-0"
                aria-label={$t('auth.settings_title')}
            >
                {#each sidebarNavItems as item (toUrl(item.href))}
                    <Button
                        variant="ghost"
                        class="w-full justify-start {url.isCurrentUrl(
                            item.href,
                            url.currentUrl,
                        )
                            ? 'bg-muted'
                            : ''}"
                        asChild
                    >
                        {#snippet children(props)}
                            <Link
                                href={toUrl(item.href)}
                                class={props.class}
                                aria-current={url.isCurrentUrl(
                                    item.href,
                                    url.currentUrl,
                                )
                                    ? 'page'
                                    : undefined}
                            >
                                {item.title}
                            </Link>
                        {/snippet}
                    </Button>
                {/each}
            </nav>
        </aside>

        <Separator class="my-6 lg:hidden" />

        <div class="min-w-0 flex-1 md:max-w-2xl">
            <section class="max-w-xl min-w-0 space-y-12">
                {@render children?.()}
            </section>
        </div>
    </div>
</div>
