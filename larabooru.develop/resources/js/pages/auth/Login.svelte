<script module lang="ts">
    export const layout = {
        title: 'auth.login_title',
        description: 'auth.login_description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { register } from '@/routes';
    import { store } from '@/routes/login';
    import { request } from '@/routes/password';
    import { t } from '@/stores/locale';

    let {
        status = '',
        canResetPassword,
    }: {
        status?: string;
        canResetPassword: boolean;
    } = $props();
</script>

<AppHead title={$t('auth.login_title')} />

{#if status}
    <div class="mb-4 text-center text-sm font-medium text-green-600">
        {status}
    </div>
{/if}

<Form
    {...store.form()}
    resetOnSuccess={['password']}
    class="flex flex-col gap-6"
>
    {#snippet children({ errors, processing })}
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">{$t('auth.email')}</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder={$t('auth.email_placeholder')}
                />
                <InputError id="email-error" message={errors.email} />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">{$t('auth.password')}</Label>
                    {#if canResetPassword}
                        <TextLink
                            href={request()}
                            class="inline-flex min-h-11 items-center text-sm"
                        >
                            {$t('auth.forgot_link')}
                        </TextLink>
                    {/if}
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder={$t('auth.password')}
                />
                <InputError id="password-error" message={errors.password} />
            </div>

            <div class="flex items-center justify-between">
                <Label for="remember" class="flex items-center space-x-3">
                    <Checkbox id="remember" name="remember" />
                    <span>{$t('auth.remember')}</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="mt-4 w-full"
                loading={processing}
                data-test="login-button"
            >
                {$t('auth.login_button')}
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            {$t('auth.no_account')}
            <TextLink href={register()}>{$t('auth.sign_up')}</TextLink>
        </div>
    {/snippet}
</Form>
