<script module lang="ts">
    export const layout = {
        title: 'auth.confirm_title',
        description: 'auth.confirm_description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import { store } from '@/routes/password/confirm';
    import { t } from '@/stores/locale';
</script>

<AppHead title={$t('auth.confirm_title')} />

<Form {...store.form()} resetOnSuccess>
    {#snippet children({ errors, processing })}
        <div class="space-y-6">
            <div class="grid gap-2">
                <Label for="password">{$t('auth.password')}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                    placeholder={$t('auth.password')}
                />
                <InputError id="password-error" message={errors.password} />
            </div>

            <div class="flex items-center">
                <Button
                    type="submit"
                    class="w-full"
                    loading={processing}
                    data-test="confirm-password-button"
                >
                    {$t('auth.confirm_button')}
                </Button>
            </div>
        </div>
    {/snippet}
</Form>
