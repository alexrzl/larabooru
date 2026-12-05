<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { t } from '@/stores/locale';
    import type { RailThumb } from '@/types/post-rail';

    let {
        open = false,
        postUlid,
        children = [],
        childCount = 0,
        oncancel,
    }: {
        open?: boolean;
        postUlid: string;
        children?: RailThumb[];
        childCount?: number;
        oncancel: () => void;
    } = $props();

    let selected = $state('');
    let processing = $state(false);

    $effect(() => {
        if (open) {
            selected = '';
        }
    });

    function submit(): void {
        if (selected === '' || processing) {
            return;
        }

        processing = true;

        router.post(
            `/posts/${postUlid}/transfer-children`,
            { new_parent_ulid: selected },
            {
                preserveScroll: true,
                onSuccess: () => oncancel(),
                onError: (errors) => {
                    toast.error(
                        Object.values(errors)[0] ?? $t('common.request_failed'),
                    );
                },
                onHttpException: () => {
                    toast.error($t('common.request_failed'));
                },
                onFinish: () => {
                    processing = false;
                },
            },
        );
    }
</script>

<Dialog {open} onOpenChange={(value) => !value && oncancel()}>
    <DialogContent class="sm:max-w-[480px]">
        <DialogTitle>{$t('posts.transfer_children_title')}</DialogTitle>
        <DialogDescription>
            {$t('posts.transfer_children_hint')}
        </DialogDescription>

        <div class="grid gap-1">
            <label for="transfer-new-parent" class="text-xs font-medium">
                {$t('posts.transfer_choose_child')}
            </label>
            <select
                id="transfer-new-parent"
                bind:value={selected}
                class="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
            >
                <option value="">
                    {$t('posts.transfer_choose_child')}…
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
                loading={processing}
                disabled={selected === ''}
                onclick={submit}
            >
                {$t('posts.transfer_children_confirm')}
            </Button>
        </div>
    </DialogContent>
</Dialog>
