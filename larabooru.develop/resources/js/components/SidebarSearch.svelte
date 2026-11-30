<script lang="ts">
    import { router, usePage } from '@inertiajs/svelte';
    import Search from '@lucide/svelte/icons/search';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /**
     * Поиск по тегам в сайдбаре — только на главной и `/posts`
     * (согласовано 2026-11-27). Отправка ведёт на `/posts?tags=…`.
     */
    const page = usePage();

    const visible = $derived.by(() => {
        const url = (page.url ?? '').split('?')[0];

        return url === '/' || url === '/posts';
    });

    let query = $state('');

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        router.get(
            '/posts',
            query.trim() === '' ? {} : { tags: query.trim() },
            {
                preserveState: false,
            },
        );
    }
</script>

{#if visible}
    <form class="px-2 pt-2" onsubmit={submit} data-slot="sidebar-search">
        <div class="relative">
            <Search
                class="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2"
            />
            <Input
                bind:value={query}
                class="h-11 pl-8 text-sm"
                placeholder={$t('home.search_placeholder_short')}
                aria-label={$t('common.search')}
                autocomplete="off"
            />
        </div>
    </form>
{/if}
