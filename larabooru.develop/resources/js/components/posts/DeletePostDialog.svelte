<script lang="ts">
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { t } from '@/stores/locale';
    import type {
        DeletePostPayload,
        RailPoolChip,
        RailThumb,
    } from '@/types/post-rail';

    type FamilyAction = 'keep' | 'reparent';
    type PoolAction = 'keep' | 'clear' | 'delete';

    let {
        open = false,
        children = [],
        childCount = 0,
        pools = [],
        processing = false,
        onconfirm,
        oncancel,
    }: {
        open?: boolean;
        children?: RailThumb[];
        childCount?: number;
        pools?: RailPoolChip[];
        processing?: boolean;
        onconfirm: (payload: DeletePostPayload) => void;
        oncancel: () => void;
    } = $props();

    let familyAction = $state<FamilyAction>('keep');
    let newParentUlid = $state('');
    let poolActions = $state<Record<string, PoolAction>>({});

    $effect(() => {
        if (!open) {
            return;
        }

        familyAction = 'keep';
        newParentUlid = '';
        poolActions = Object.fromEntries(
            pools.map((pool) => [pool.ulid, 'keep' as PoolAction]),
        );
    });

    function confirm(): void {
        onconfirm({
            family_action: familyAction,
            new_parent_ulid: familyAction === 'reparent' ? newParentUlid : null,
            pool_actions: pools.map((pool) => ({
                ulid: pool.ulid,
                action: poolActions[pool.ulid] ?? 'keep',
            })),
        });
    }

    const canConfirm = $derived(
        familyAction === 'keep' || newParentUlid !== '',
    );
</script>

<Dialog {open} onOpenChange={(value) => !value && oncancel()}>
    <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-[560px]">
        <DialogTitle>{$t('common.delete')}</DialogTitle>
        <DialogDescription>{$t('posts.delete_confirm')}</DialogDescription>

        {#if childCount > 0}
            <fieldset class="grid gap-3">
                <legend class="text-sm font-medium">
                    {$t('posts.delete_family_title')}
                </legend>

                <label
                    class="flex cursor-pointer gap-2 rounded-md border p-3 text-sm"
                >
                    <input
                        type="radio"
                        name="family-action"
                        value="keep"
                        bind:group={familyAction}
                        class="mt-1"
                    />
                    <span class="grid gap-1">
                        <span class="font-medium">
                            {$t('posts.delete_family_keep')}
                        </span>
                        <span class="text-muted-foreground text-xs">
                            {$t('posts.delete_family_keep_hint')}
                        </span>
                    </span>
                </label>

                <label
                    class="flex cursor-pointer gap-2 rounded-md border p-3 text-sm"
                >
                    <input
                        type="radio"
                        name="family-action"
                        value="reparent"
                        bind:group={familyAction}
                        class="mt-1"
                        disabled={children.length === 0}
                    />
                    <span class="grid gap-1">
                        <span class="font-medium">
                            {$t('posts.delete_family_reparent')}
                        </span>
                        <span class="text-muted-foreground text-xs">
                            {$t('posts.delete_family_reparent_hint')}
                        </span>
                    </span>
                </label>

                {#if familyAction === 'reparent'}
                    <div class="grid gap-1 pl-6">
                        <label
                            for="delete-new-parent"
                            class="text-xs font-medium"
                        >
                            {$t('posts.delete_choose_parent')}
                        </label>
                        <select
                            id="delete-new-parent"
                            bind:value={newParentUlid}
                            class="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
                        >
                            <option value="">
                                {$t('posts.delete_choose_parent')}…
                            </option>
                            {#each children as child (child.ulid)}
                                <option value={child.ulid}>
                                    {$t('posts.post_card_id', { id: child.id })}
                                </option>
                            {/each}
                        </select>
                        {#if childCount > children.length}
                            <p class="text-muted-foreground text-xs">
                                {$t('posts.delete_children_note', {
                                    count: childCount,
                                    shown: children.length,
                                })}
                            </p>
                        {/if}
                    </div>
                {/if}
            </fieldset>
        {/if}

        {#if pools.length > 0}
            <fieldset class="grid gap-3">
                <legend class="text-sm font-medium">
                    {$t('posts.delete_pools_title')}
                </legend>

                {#each pools as pool (pool.ulid)}
                    <div class="grid gap-2 rounded-md border p-3">
                        <p class="text-sm font-medium">{pool.name}</p>

                        <label class="flex items-start gap-2 text-sm">
                            <input
                                type="radio"
                                name={`pool-${pool.ulid}`}
                                value="keep"
                                checked={(poolActions[pool.ulid] ?? 'keep') ===
                                    'keep'}
                                onchange={() =>
                                    (poolActions[pool.ulid] = 'keep')}
                                class="mt-1"
                            />
                            <span class="grid gap-0.5">
                                <span>{$t('posts.delete_pool_keep')}</span>
                                <span class="text-muted-foreground text-xs">
                                    {$t('posts.delete_pool_keep_hint')}
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-2 text-sm">
                            <input
                                type="radio"
                                name={`pool-${pool.ulid}`}
                                value="clear"
                                checked={(poolActions[pool.ulid] ?? 'keep') ===
                                    'clear'}
                                onchange={() =>
                                    (poolActions[pool.ulid] = 'clear')}
                                class="mt-1"
                            />
                            <span class="grid gap-0.5">
                                <span>{$t('posts.delete_pool_clear')}</span>
                                <span class="text-muted-foreground text-xs">
                                    {$t('posts.delete_pool_clear_hint')}
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-2 text-sm">
                            <input
                                type="radio"
                                name={`pool-${pool.ulid}`}
                                value="delete"
                                checked={(poolActions[pool.ulid] ?? 'keep') ===
                                    'delete'}
                                onchange={() =>
                                    (poolActions[pool.ulid] = 'delete')}
                                class="mt-1"
                            />
                            <span class="grid gap-0.5">
                                <span>{$t('posts.delete_pool_delete')}</span>
                                <span class="text-muted-foreground text-xs">
                                    {$t('posts.delete_pool_delete_hint')}
                                </span>
                            </span>
                        </label>
                    </div>
                {/each}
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
                {$t('posts.delete_wizard_confirm')}
            </Button>
        </div>
    </DialogContent>
</Dialog>
