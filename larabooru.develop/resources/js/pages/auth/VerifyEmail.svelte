<script module lang="ts">
    export const layout = {
        title: 'auth.verify_title',
        description: 'auth.verify_description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { logout } from '@/routes';
    import { send } from '@/routes/verification';
    import { t } from '@/stores/locale';

    let {
        status = '',
    }: {
        status?: string;
    } = $props();
</script>

<AppHead title={$t('auth.verify_title')} />

{#if status === 'verification-link-sent'}
    <div class="mb-4 text-center text-sm font-medium text-green-600">
        {$t('auth.verify_sent')}
    </div>
{/if}

<Form {...send.form()} class="space-y-6 text-center">
    {#snippet children({ processing })}
        <Button type="submit" loading={processing} variant="secondary">
            {$t('auth.resend_button')}
        </Button>

        <TextLink href={logout()} as="button" class="mx-auto block text-sm">
            {$t('auth.log_out')}
        </TextLink>
    {/snippet}
</Form>
