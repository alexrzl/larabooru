<script lang="ts">
    import { cn } from '@/lib/utils';
    import { postPath } from '@/lib/post-url';
    import PostCard from './PostCard.svelte';
    import { EmptyState } from '@/components/ui/empty-state';
    import type { PostCardData } from '@/types/post';

    let {
        posts,
        href,
        emptyTitle,
        emptyDescription,
        class: className = '',
    }: {
        posts: PostCardData[];
        /**
         * Куда ведёт карточка. По умолчанию — гибридный адрес поста (D-1):
         * `/posts/{id}` для публичного активного поста (см. `lib/post-url.ts`).
         */
        href?: (post: PostCardData) => string;
        emptyTitle?: string;
        emptyDescription?: string;
        class?: string;
    } = $props();

    /** Первые карточки грузим сразу, остальные — лениво (TZ_AI.md 6.3). */
    const eagerCount = 8;

    const link = $derived(href ?? postPath);
</script>

{#if posts.length === 0 && emptyTitle}
    <EmptyState title={emptyTitle} description={emptyDescription} />
{:else}
    <div
        data-slot="post-grid"
        class={cn(
            'grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5',
            className,
        )}
    >
        {#each posts as post, index (post.ulid)}
            <PostCard {post} href={link(post)} eager={index < eagerCount} />
        {/each}
    </div>
{/if}
