<script lang="ts">
    import { Link, router, useForm, usePage } from '@inertiajs/svelte';
    import XIcon from '@lucide/svelte/icons/x';
    import { toast } from 'svelte-sonner';
    import AppHead from '@/components/AppHead.svelte';
    import RemoveFromPoolDialog from '@/components/pools/RemoveFromPoolDialog.svelte';
    import InputError from '@/components/InputError.svelte';
    import PoolModal from '@/components/pools/PoolModal.svelte';
    import { PostGrid } from '@/components/posts';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { PoolPostData, RemoveFromPoolPayload } from '@/types/post';

    type PoolRow = {
        ulid: string;
        name: string;
        description: string | null;
        post_count: number;
        is_public: boolean;
        creator_name: string | null;
        created_at: string | null;
    };

    /** Props — docs/props-contract.md, `Pools/Show` (10.3). */
    interface Props {
        pool: PoolRow;
        posts: PoolPostData[];
        can: {
            update: boolean;
            delete: boolean;
            add_post: boolean;
            reparent: boolean;
        };
    }

    let { pool, posts, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    const form = useForm({ post_id: '' });

    function addPost(event: SubmitEvent): void {
        event.preventDefault();

        form.post(`/pools/${pool.ulid}/posts`, {
            preserveScroll: true,
            onSuccess: () => form.reset('post_id'),
        });
    }

    /** Пост, который собираемся убрать из пула (подтверждение в диалоге). */
    let removeTarget = $state<PoolPostData | null>(null);
    let removing = $state(false);

    function removePost(payload: RemoveFromPoolPayload): void {
        if (removeTarget === null || removing) {
            return;
        }

        removing = true;

        router.delete(`/pools/${pool.ulid}/posts/${removeTarget.ulid}`, {
            data: payload,
            preserveScroll: true,
            onHttpException: () => {
                toast.error($t('common.request_failed'));
            },
            onFinish: () => {
                removing = false;
                removeTarget = null;
            },
        });
    }
</script>

<AppHead title={pool.name} />

<div class="flex flex-col gap-5" data-page="pools-show">
    <header class="flex flex-wrap items-start justify-between gap-2">
        <div class="grid gap-1">
            <h1 class="text-lg font-semibold">{pool.name}</h1>
            <p class="text-muted-foreground text-sm">
                {pool.creator_name ?? '—'} · {$t('common.posts_count')}: {pool.post_count}
                {#if !pool.is_public}· {$t('common.visibility')}: private{/if}
            </p>
            {#if pool.description}
                <p class="max-w-2xl text-sm whitespace-pre-line">
                    {pool.description}
                </p>
            {/if}
        </div>

        {#if can.update}
            <Button
                variant="outline"
                size="sm"
                type="button"
                onclick={() => openModal('edit')}
            >
                {$t('common.edit')}
            </Button>
        {/if}
    </header>

    {#if can.add_post}
        <form
            class="flex flex-wrap items-end gap-2 rounded-lg border p-3"
            onsubmit={addPost}
        >
            <div class="grid flex-1 gap-1">
                <label class="text-xs" for="pool-post-id">
                    {$t('common.post_id_hint')}
                </label>
                <Input
                    id="pool-post-id"
                    bind:value={form.post_id}
                    placeholder="01H…"
                />
                <InputError message={form.errors.post_id} />
            </div>
            <Button
                type="submit"
                loading={form.processing}
                disabled={form.post_id === ''}
            >
                {$t('pools.add_to_pool')}
            </Button>
        </form>
    {/if}

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('pools.pool_posts')}</h2>

        {#if can.update}
            <PostGrid
                {posts}
                badge={(post) => {
                    const item = post as PoolPostData;

                    if (!item.is_variant) {
                        return null;
                    }

                    return item.parent_in_pool
                        ? $t('pools.badge_variant')
                        : $t('pools.badge_parent_outside');
                }}
                emptyTitle={$t('common.posts_empty')}
                emptyDescription={$t('common.posts_empty_hint')}
            >
                {#snippet actions(post)}
                    <button
                        type="button"
                        class="border-muted-foreground/40 text-muted-foreground inline-flex size-11 items-center justify-center rounded-md border transition-colors hover:border-destructive hover:text-destructive focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none md:size-8"
                        aria-label={`${$t('pools.remove_post')}: ${post.id}`}
                        title={$t('pools.remove_post')}
                        data-test="pool-remove-post"
                        onclick={() => (removeTarget = post as PoolPostData)}
                    >
                        <XIcon class="size-4" />
                    </button>
                {/snippet}
            </PostGrid>
        {:else}
            <PostGrid
                {posts}
                badge={(post) => {
                    const item = post as PoolPostData;

                    if (!item.is_variant) {
                        return null;
                    }

                    return item.parent_in_pool
                        ? $t('pools.badge_variant')
                        : $t('pools.badge_parent_outside');
                }}
                emptyTitle={$t('common.posts_empty')}
                emptyDescription={$t('common.posts_empty_hint')}
            />
        {/if}
    </section>
</div>

{#if modal.name === 'edit'}
    <PoolModal mode="edit" {pool} />
{/if}

<RemoveFromPoolDialog
    open={removeTarget !== null}
    post={removeTarget}
    canReparent={can.reparent}
    processing={removing}
    oncancel={() => (removeTarget = null)}
    onconfirm={removePost}
/>
