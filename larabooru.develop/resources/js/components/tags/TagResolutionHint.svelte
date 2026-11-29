<script lang="ts">
    import { t } from '@/stores/locale';

    /**
     * Подсказка под полем тегов: что произойдёт при сохранении (ADR-0010).
     *
     * Алиасы (`golden_hair → blonde_hair`), импликации («будет добавлено»)
     * и новые теги считает `GET /api/v1/tags/resolve` тем же сервисом, что
     * применяет `UpdatePostTagsAction` — предпросмотр совпадает с сохранением.
     */
    type Resolution = {
        resolved: string[];
        aliases: { from: string; to: string }[];
        implications: string[];
        unknown: string[];
    };

    let { tags = '' }: { tags?: string } = $props();

    let data = $state<Resolution | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const hasChanges = $derived(
        data !== null &&
            (data.aliases.length > 0 ||
                data.implications.length > 0 ||
                data.unknown.length > 0),
    );

    $effect(() => {
        const value = tags.trim();

        if (timer !== undefined) {
            clearTimeout(timer);
        }

        if (value === '') {
            data = null;

            return;
        }

        timer = setTimeout(() => void load(value), 300);
    });

    async function load(value: string): Promise<void> {
        try {
            const response = await fetch(
                `/api/v1/tags/resolve?tags=${encodeURIComponent(value)}`,
                { headers: { Accept: 'application/json' } },
            );

            data = response.ok ? ((await response.json()) as Resolution) : null;
        } catch {
            data = null;
        }
    }
</script>

{#if hasChanges && data}
    <div
        class="text-muted-foreground grid min-w-0 gap-0.5 text-xs"
        data-slot="tag-resolution"
    >
        {#if data.aliases.length > 0}
            <div>
                {$t('tags.resolution_aliases')}:
                {#each data.aliases as alias (alias.from)}
                    <span class="font-mono">{alias.from}</span> →
                    <span class="font-mono">
                        {alias.to}
                    </span>{#if alias !== data.aliases[data.aliases.length - 1]},{/if}
                {/each}
            </div>
        {/if}

        {#if data.implications.length > 0}
            <div>
                {$t('tags.resolution_added')}:
                <span class="font-mono break-words">
                    {data.implications.join(', ')}
                </span>
            </div>
        {/if}

        {#if data.unknown.length > 0}
            <div>
                {$t('tags.resolution_new')}:
                <span class="font-mono break-words">
                    {data.unknown.join(', ')}
                </span>
            </div>
        {/if}
    </div>
{/if}
