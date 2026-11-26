<script lang="ts">
    /**
     * Марка Larabooru: сетка 2×2 (три плитки currentColor + акцентная), как на
     * фавиконе `public/favicon.svg`. Цвет плиток наследуется от `text-*`,
     * акцентная — фирменный оранжевый (не зависит от темы).
     */
    let {
        class: className = '',
        ...rest
    }: {
        class?: string;
        [key: string]: unknown;
    } = $props();
</script>

<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 64 64"
    class={className}
    aria-hidden="true"
    {...rest}
>
    <rect x="14" y="14" width="15" height="15" rx="4" fill="currentColor" />
    <rect x="14" y="35" width="15" height="15" rx="4" fill="currentColor" />
    <rect x="35" y="35" width="15" height="15" rx="4" fill="currentColor" />
    <rect x="35" y="14" width="15" height="15" rx="4" fill="#f97316" />
</svg>
