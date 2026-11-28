<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import { PostGrid } from '@/components/posts';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';

    /**
     * Props — `Posts/Favorites` (docs/props-contract.md; страница добавлена
     * в AI-Фазе 7.3 по образцу `Posts/Index`).
     */
    interface Props {
        posts: {
            data: PostCardData[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: {
            create_post: boolean;
        };
    }

    let { posts }: Props = $props();
</script>

<AppHead title={$t('common.favorites')} />

<div class="flex flex-col gap-4" data-page="posts-favorites">
    <h1 class="text-lg font-semibold">
        {$t('common.favorites')}
        <span class="text-muted-foreground text-sm font-normal">
            {posts.meta.total}
        </span>
    </h1>

    <PostGrid
        posts={posts.data}
        emptyTitle={$t('posts.favorites_empty')}
        emptyDescription={$t('common.posts_empty_hint')}
    />

    <PaginationLinks links={posts.links} />
</div>
