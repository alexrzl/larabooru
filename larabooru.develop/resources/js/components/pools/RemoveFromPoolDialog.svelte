<script lang="ts">
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { t } from '@/stores/locale';
    import type { PoolPostData, RemoveFromPoolPayload } from '@/types/post';

    type Mode = 'only' | 'with_children' | 'reparent';

    let {
        open = false,
        post = null,
        canReparent = false,
        processing = false,
        onconfirm,
        oncancel,
    }: {
        open?: boolean;
        post?: PoolPostData | null;
        canReparent?: boolean;
        processing?: boolean;
        onconfirm: (payload: RemoveFromPoolPayload) => void;
        oncancel: () => void;
    } = $props();

    let mode = $state<Mode>('only');
    let newParentUlid = $state('');

    $effect(() => {
        if (!open) {
            return;
        }

        mode = 'only';
        newParentUlid = '';
    });

    const hasChildren = $derived((post?.children_in_pool.length ?? 0) > 0);
    const canConfirm = $derived(mode !== 'reparent' || newParentUlid !== '');

    function confirm(): void {
        onconfirm({
            with_children: mode === 'with_children',
            new_parent_ulid: mode === 'reparent' ? newParentUlid : null,
        });
    }
</script>

<Dialog {open} onOpenChange={(value) => !value && oncancel()}>
    <DialogContent class="sm:max-w-[520px]">
        <DialogTitle>{$t('pools.remove_post')}</DialogTitle>
        <DialogDescription>{$t('pools.remove_post_confirm')}</DialogDescription>

        {#if hasChildren}
            <fieldset class="grid gap-3">
                <legend class="text-sm font-medium">
                    {$t('pools.remove_children_title')}
                </legend>

                <label
                    class="flex items-start gap-2 rounded-md border p-3 text-sm"
                >
                    <input
                        type="radio"
                        name="pool-remove-mode"
                        value="only"
                        bind:group={mode}
                        class="mt-1"
                    />
                    <span class="grid gap-0.5">
                        <span class="font-medium">
                            {$t('pools.remove_only')}
                        </span>
                        <span class="text-muted-foreground text-xs">
                            {$t('pools.remove_only_hint')}
                        </span>
                    </span>
                </label>

                <label
                    class="flex items-start gap-2 rounded-md border p-3 text-sm"
                >
                    <input
                        type="radio"
                        name="pool-remove-mode"
                        value="with_children"
                        bind:group={mode}
                        class="mt-1"
                    />
                    <span class="grid gap-0.5">
                        <span class="font-medium">
                            {$t('pools.remove_with_children')}
                        </span>
                        <span class="text-muted-foreground text-xs">
                            {$t('pools.remove_with_children_hint')}
                        </span>
                    </span>
                </label>

                {#if canReparent}
                    <label
                        class="flex items-start gap-2 rounded-md border p-3 text-sm"
                    >
                        <input
                            type="radio"
                            name="pool-remove-mode"
                            value="reparent"
                            bind:group={mode}
                            class="mt-1"
                        />
                        <span class="grid gap-0.5">
                            <span class="font-medium">
                                {$t('pools.remove_reparent')}
                            </span>
                            <span class="text-muted-foreground text-xs">
                                {$t('pools.remove_reparent_hint')}
                            </span>
                        </span>
                    </label>

                    {#if mode === 'reparent' && post !== null}
                        <div class="grid gap-1 pl-6">
                            <label
                                for="pool-remove-new-parent"
                                class="text-xs font-medium"
                            >
                                {$t('pools.remove_choose_parent')}
                            </label>
                            <select
                                id="pool-remove-new-parent"
                                bind:value={newParentUlid}
                                class="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
                            >
                                <option value="">
                                    {$t('pools.remove_choose_parent')}…
                                </option>
                                {#each post.children_in_pool as child (child.ulid)}
                                    <option value={child.ulid}>
                                        {$t('posts.post_card_id', {
                                            id: child.id,
                                        })}
                                    </option>
                                {/each}
                            </select>
                        </div>
                    {/if}
                {/if}
            </fieldset>
        {/if}

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button
                type="button"
                variant="outline"
                disabled={processing}
                onclick={oncancel}
            >
                {$t('common.cancel')}
            </Button>
            <Button
                type="button"
                variant="destructive"
                loading={processing}
                disabled={!canConfirm}
                onclick={confirm}
            >
                {$t('pools.remove_post')}
            </Button>
        </div>
    </DialogContent>
</Dialog>
