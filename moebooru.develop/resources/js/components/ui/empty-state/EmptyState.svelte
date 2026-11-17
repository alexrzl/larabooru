<script lang="ts">
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

    let {
        title,
        description,
        icon,
        action,
        class: className = '',
    }: {
        title: string;
        description?: string;
        /** Иконка пустого состояния (например, `InboxIcon`). */
        icon?: Snippet;
        /** Кнопка или ссылка действия. */
        action?: Snippet;
        class?: string;
    } = $props();
</script>

<div
    data-slot="empty-state"
    class={cn(
        'flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed px-6 py-12 text-center',
        className,
    )}
>
    {#if icon}
        <div class="text-muted-foreground [&_svg]:size-8">
            {@render icon()}
        </div>
    {/if}

    <div class="grid gap-1">
        <p class="text-sm font-medium">{title}</p>
        {#if description}
            <p class="text-muted-foreground text-sm">{description}</p>
        {/if}
    </div>

    {#if action}
        {@render action()}
    {/if}
</div>
