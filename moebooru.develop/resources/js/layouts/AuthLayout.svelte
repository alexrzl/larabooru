<script lang="ts">
    import type { Snippet } from 'svelte';
    import AuthLayout from '@/layouts/auth/AuthSimpleLayout.svelte';
    import { t } from '@/stores/locale';

    // Страницы экспортируют `layout = { title: 'auth.login_title', … }` — это ключи
    // перевода; литералы тоже работают (переводчик вернёт сам ключ).
    let {
        title = '',
        description = '',
        children,
    }: {
        title?: string;
        description?: string;
        children?: Snippet;
    } = $props();
</script>

<AuthLayout title={$t(title)} description={$t(description)}>
    {@render children?.()}
</AuthLayout>
