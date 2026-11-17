<script lang="ts">
    let {
        message = '',
        id,
        class: className = '',
    }: {
        message?: string;
        id?: string;
        class?: string;
    } = $props();
</script>

{#if message}
    <div class={className}>
        <p {id} class="text-sm text-red-600 dark:text-red-500">{message}</p>
    </div>
{/if}
