<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import { Label } from '@/components/ui/label';
    import { t } from '@/stores/locale';
</script>

<div class="space-y-6">
    <Heading
        variant="small"
        title={$t('auth.delete_account_title')}
        description={$t('auth.delete_account_description')}
    />
    <div
        class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10"
    >
        <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
            <p class="font-medium">{$t('auth.warning')}</p>
            <p class="text-sm">{$t('auth.delete_account_warning')}</p>
        </div>
        <Dialog>
            <DialogTrigger asChild>
                {#snippet children(triggerProps)}
                    <Button
                        variant="destructive"
                        data-test="delete-user-button"
                        {...triggerProps}
                    >
                        {$t('auth.delete_account_button')}
                    </Button>
                {/snippet}
            </DialogTrigger>
            <DialogContent>
                <Form
                    {...ProfileController.destroy.form()}
                    class="space-y-6"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <div class="space-y-3">
                            <DialogTitle>
                                {$t('auth.delete_account_confirm')}
                            </DialogTitle>
                            <DialogDescription>
                                {$t('auth.delete_account_confirm_description')}
                            </DialogDescription>
                        </div>

                        <div class="grid gap-2">
                            <Label for="password" class="sr-only">
                                {$t('auth.password')}
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder={$t('auth.password')}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose asChild>
                                {#snippet children(closeProps)}
                                    <Button variant="secondary" {...closeProps}>
                                        {$t('common.cancel')}
                                    </Button>
                                {/snippet}
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                data-test="confirm-delete-user-button"
                            >
                                {$t('auth.delete_account_button')}
                            </Button>
                        </DialogFooter>
                    {/snippet}
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</div>
