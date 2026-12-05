<script module lang="ts">
    export const layout = {
        title: 'auth.forgot_title',
        description: 'auth.forgot_description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { login } from '@/routes';
    import { email } from '@/routes/password';
    import { t } from '@/stores/locale';

    let {
        status = '',
    }: {
        status?: string;
    } = $props();
</script>

<AppHead title={$t('auth.forgot_title')} />

{#if status}
    <div class="mb-4 text-center text-sm font-medium text-green-600">
        {status}
    </div>
{/if}

<div class="space-y-6">
    <Form {...email.form()}>
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="email">{$t('auth.email')}</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    placeholder={$t('auth.email_placeholder')}
                />
                <InputError id="email-error" message={errors.email} />
            </div>

            <div class="my-6 flex items-center justify-start">
                <Button
                    type="submit"
                    class="w-full"
                    loading={processing}
                    data-test="email-password-reset-link-button"
                >
                    {$t('auth.forgot_button')}
                </Button>
            </div>
        {/snippet}
    </Form>

    <div class="space-x-1 text-center text-sm text-muted-foreground">
        <span>{$t('auth.or_return')}</span>
        <TextLink href={login()}>{$t('auth.log_in')}</TextLink>
    </div>
</div>
