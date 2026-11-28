<script lang="ts">
    import { Link, useForm, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PoolModal from '@/components/pools/PoolModal.svelte';
    import { PostGrid } from '@/components/posts';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';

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
        posts: PostCardData[];
        can: {
            update: boolean;
            delete: boolean;
            add_post: boolean;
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
        <PostGrid
            {posts}
            emptyTitle={$t('common.posts_empty')}
            emptyDescription={$t('common.posts_empty_hint')}
        />
    </section>
</div>

{#if modal.name === 'edit'}
    <PoolModal mode="edit" {pool} />
{/if}
