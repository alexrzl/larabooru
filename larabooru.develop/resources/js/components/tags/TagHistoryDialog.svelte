<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import { t } from '@/stores/locale';

    /**
     * История тега: просмотр, откат, отключение и мягкое удаление.
     *
     * Данные тянем обычным `fetch` — история нужна по требованию и не должна
     * раздувать props страницы тегов. Доступ проверяется на сервере
     * (`TagPolicy::manageHistory`), кнопка показывается только модераторам/админам.
     */
    type Entry = {
        id: number;
        action: string;
        changes: Record<string, { from: unknown; to: unknown }> | null;
        user: string | null;
        created_at: string | null;
    };

    type Payload = {
        history: Entry[];
        tag: {
            ulid: string;
            name: string;
            is_disabled: boolean;
            deleted: boolean;
        };
    };

    let {
        tag,
    }: { tag: { slug: string; name: string; is_disabled?: boolean } } =
        $props();

    let open = $state(false);
    let loading = $state(false);
    let payload = $state<Payload | null>(null);

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();

    const fieldLabel = (field: string): string =>
        ({
            name: 'название',
            category: 'категория',
            is_ambiguous: 'неоднозначный',
            is_disabled: 'отключён',
            is_protected: 'защита',
            deleted_at: 'удаление',
            revert_of: 'откат',
            state: 'состояние',
        })[field] ?? field;

    const actionLabel = (action: string): string =>
        ({
            update: 'изменение',
            disable: 'отключение',
            enable: 'включение',
            delete: 'удаление',
            restore: 'восстановление',
            revert: 'откат',
            create: 'создание',
        })[action] ?? action;

    const valueText = (value: unknown): string => {
        if (value === null || value === undefined) {
            return '—';
        }

        if (typeof value === 'boolean') {
            return value ? 'да' : 'нет';
        }

        if (typeof value === 'object') {
            return JSON.stringify(value);
        }

        return String(value);
    };

    async function load(): Promise<void> {
        loading = true;

        try {
            const response = await fetch(`/tags/${tag.slug}/history`, {
                headers: { Accept: 'application/json' },
            });

            payload = response.ok ? ((await response.json()) as Payload) : null;
        } finally {
            loading = false;
        }
    }

    function onOpenChange(next: boolean): void {
        open = next;

        if (next) {
            void load();
        }
    }

    function post(url: string, method: 'patch' | 'delete' = 'patch'): void {
        router.visit(url, {
            method,
            preserveScroll: true,
            onSuccess: () => void load(),
        });
    }

    function revert(entry: Entry): void {
        router.visit(`/tags/${tag.slug}/history/${entry.id}/revert`, {
            method: 'post',
            preserveScroll: true,
            onSuccess: () => void load(),
        });
    }

    const disabled = $derived(
        payload?.tag.is_disabled ?? tag.is_disabled ?? false,
    );
</script>

<Dialog {open} {onOpenChange}>
    <DialogTrigger>
        {#snippet children(props)}
            <button
                type="button"
                class="text-xs underline-offset-2 hover:underline"
                data-test="tag-history"
                {...props}
            >
                {$t('tags.history')}
            </button>
        {/snippet}
    </DialogTrigger>

    <DialogContent class="sm:max-w-[640px]">
        <div class="grid gap-1">
            <DialogTitle>{$t('tags.history')}: {tag.name}</DialogTitle>
            <DialogDescription>{$t('tags.history_hint')}</DialogDescription>
        </div>

        <div class="flex flex-wrap gap-2">
            {#if disabled}
                <Button
                    size="sm"
                    variant="outline"
                    onclick={() => post(`/tags/${tag.slug}/enable`)}
                >
                    {$t('tags.enable')}
                </Button>
            {:else}
                <Button
                    size="sm"
                    variant="outline"
                    onclick={() => post(`/tags/${tag.slug}/disable`)}
                >
                    {$t('tags.disable')}
                </Button>
            {/if}

            {#if payload?.tag.deleted}
                <Button
                    size="sm"
                    variant="outline"
                    onclick={() => post(`/tags/${tag.slug}/restore`, 'patch')}
                >
                    {$t('tags.restore')}
                </Button>
            {:else}
                <Button
                    size="sm"
                    variant="destructive"
                    onclick={() => post(`/tags/${tag.slug}`, 'delete')}
                >
                    {$t('tags.delete_tag')}
                </Button>
            {/if}
        </div>

        {#if loading}
            <p class="text-muted-foreground text-sm">
                {$t('tags.history_loading')}
            </p>
        {:else if payload === null}
            <p class="text-muted-foreground text-sm">
                {$t('tags.history_empty')}
            </p>
        {:else if payload.history.length === 0}
            <p class="text-muted-foreground text-sm">
                {$t('tags.history_empty')}
            </p>
        {:else}
            <ul
                class="grid max-h-[420px] gap-2 overflow-y-auto"
                data-slot="tag-history"
            >
                {#each payload.history as entry (entry.id)}
                    <li class="rounded-md border p-2 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">
                                {actionLabel(entry.action)}
                            </span>
                            <span class="text-muted-foreground text-xs">
                                {entry.user ?? '—'} · {formatDate(
                                    entry.created_at,
                                )}
                            </span>
                            {#if entry.action !== 'revert'}
                                <button
                                    type="button"
                                    class="ml-auto text-xs underline-offset-2 hover:underline"
                                    data-test="tag-history-revert"
                                    onclick={() => revert(entry)}
                                >
                                    {$t('tags.revert')}
                                </button>
                            {/if}
                        </div>

                        {#if entry.changes}
                            <ul
                                class="text-muted-foreground mt-1 grid gap-0.5 text-xs"
                            >
                                {#each Object.entries(entry.changes) as [field, pair] (field)}
                                    <li>
                                        {fieldLabel(field)}:
                                        {valueText(pair?.from)} → {valueText(
                                            pair?.to,
                                        )}
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </li>
                {/each}
            </ul>
        {/if}
    </DialogContent>
</Dialog>
