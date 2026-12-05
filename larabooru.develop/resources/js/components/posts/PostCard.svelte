<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { cn } from '@/lib/utils';
    import { Badge } from '@/components/ui/badge';
    import { t } from '@/stores/locale';
    import { isVideoPost, type PostCardData } from '@/types/post';

    let {
        post,
        href,
        eager = false,
        badge = null,
        class: className = '',
    }: {
        post: PostCardData;
        href?: string;
        /** Отключить ленивую загрузку (первые карточки сетки). */
        eager?: boolean;
        /** Необязательный бейдж поверх картинки (например, «вариант»). */
        badge?: string | null;
        class?: string;
    } = $props();

    const video = $derived(isVideoPost(post));

    const ratingClasses: Record<string, string> = {
        safe: 'bg-emerald-600/90 text-white',
        questionable: 'bg-amber-600/90 text-white',
        explicit: 'bg-rose-600/90 text-white',
    };

    const cardClass = $derived(
        cn(
            'group relative block overflow-hidden rounded-lg border bg-muted/30 transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none',
            className,
        ),
    );
</script>

{#snippet content()}
    {#if video}
        <!-- Видео-пост: постер — кадр (`post_files.type = 'preview'`), без автовоспроизведения
             (TZ_AI.md 6.3). Источник — `sample` (WebM-транскод, Фаза 3). -->
        <video
            src={post.sample_url ?? undefined}
            poster={post.preview_url ?? undefined}
            width={post.width ?? undefined}
            height={post.height ?? undefined}
            preload={eager ? 'metadata' : 'none'}
            muted
            playsinline
            loop
            class="aspect-square size-full object-cover"
            data-slot="post-card-video"
        ></video>
    {:else}
        <img
            src={post.preview_url ?? undefined}
            alt=""
            width={post.width ?? undefined}
            height={post.height ?? undefined}
            loading={eager ? 'eager' : 'lazy'}
            decoding="async"
            class="aspect-square size-full object-cover"
            data-slot="post-card-image"
        />
    {/if}

    <div
        class="pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between gap-1 p-1.5"
    >
        <Badge
            class={cn(
                'uppercase',
                ratingClasses[post.rating] ?? 'bg-muted text-foreground',
            )}
        >
            {post.rating}
        </Badge>

        <div class="flex items-center gap-1">
            {#if post.is_favorited}
                <Badge class="bg-rose-600/90 text-white" aria-hidden="true">
                    ♥
                </Badge>
            {/if}
            <Badge class="bg-black/60 text-white">{post.score}</Badge>
        </div>
    </div>

    {#if post.tags.length > 0}
        <div
            class="pointer-events-none absolute inset-x-0 bottom-0 flex flex-wrap gap-1 bg-gradient-to-t from-black/60 to-transparent p-1.5"
        >
            {#each post.tags.slice(0, 4) as tag (tag)}
                <span
                    class="min-w-0 max-w-full truncate text-[10px] text-white/90"
                >
                    {tag.replace(/_/g, ' ')}
                </span>
            {/each}
        </div>
    {/if}

    {#if badge}
        <span
            class="pointer-events-none absolute top-9 left-1.5 rounded bg-black/60 px-1.5 py-0.5 text-[10px] text-white"
        >
            {badge}
        </span>
    {/if}
{/snippet}

{#if href}
    <!-- Inertia-переход вместо полной перезагрузки (F10).
         Волна 19: `aria-label` не содержит видимый текст карточки (WCAG 2.5.3
         label-in-name), поэтому имя ссылки собирается из содержимого, а
         «Пост #N» добавлен скрытым текстом. -->
    <Link {href} class={cardClass} data-slot="post-card">
        <span class="sr-only">
            {$t('posts.post_card_id', { id: post.id })}
        </span>
        {@render content()}
    </Link>
{:else}
    <div class={cardClass} data-slot="post-card">
        {@render content()}
    </div>
{/if}
