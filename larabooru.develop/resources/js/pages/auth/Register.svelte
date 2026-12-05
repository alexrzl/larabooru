<script module lang="ts">
    export const layout = {
        title: 'auth.register_title',
        description: 'auth.register_description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { login } from '@/routes';
    import { store } from '@/routes/register';
    import { t } from '@/stores/locale';

    let { passwordRules }: { passwordRules: string } = $props();
</script>

<AppHead title={$t('auth.register_title')} />

<Form
    {...store.form()}
    resetOnSuccess={['password', 'password_confirmation']}
    class="flex flex-col gap-6"
>
    {#snippet children({ errors, processing })}
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">{$t('auth.name')}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autocomplete="name"
                    name="name"
                    placeholder={$t('auth.name_placeholder')}
                />
                <InputError id="name-error" message={errors.name} />
            </div>

            <div class="grid gap-2">
                <Label for="email">{$t('auth.email')}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autocomplete="email"
                    name="email"
                    placeholder={$t('auth.email_placeholder')}
                />
                <InputError id="email-error" message={errors.email} />
            </div>

            <div class="grid gap-2">
                <Label for="handle">{$t('common.handle')}</Label>
                <Input
                    id="handle"
                    type="text"
                    autocomplete="username"
                    name="handle"
                    placeholder="nickname"
                />
                <p class="text-muted-foreground text-xs">
                    {$t('common.handle_hint')}
                </p>
                <InputError id="handle-error" message={errors.handle} />
            </div>

            <div class="grid gap-2">
                <Label for="password">{$t('auth.password')}</Label>
                <PasswordInput
                    id="password"
                    required
                    autocomplete="new-password"
                    name="password"
                    placeholder={$t('auth.password')}
                    passwordrules={passwordRules}
                />
                <InputError id="password-error" message={errors.password} />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">
                    {$t('auth.password_confirm')}
                </Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder={$t('auth.password_confirm')}
                    passwordrules={passwordRules}
                />
                <InputError
                    id="password_confirmation-error"
                    message={errors.password_confirmation}
                />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                loading={processing}
                data-test="register-user-button"
            >
                {$t('auth.register_button')}
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            {$t('auth.have_account')}
            <TextLink href={login()} class="underline underline-offset-4">
                {$t('auth.log_in')}
            </TextLink>
        </div>
    {/snippet}
</Form>
