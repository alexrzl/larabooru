<script lang="ts">
    import { router, useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    type SubscriptionRow = {
        id: number;
        name: string;
        tag_query: string;
        is_visible_on_profile: boolean;
    };

    /** Props — `Profile/Subscriptions` (docs/props-contract.md; добавлена в AI-Фазе 7.2). */
    interface Props {
        subscriptions: SubscriptionRow[];
        can: { update: boolean };
    }

    let { subscriptions, can }: Props = $props();

    const form = useForm({
        name: '',
        tag_query: '',
        is_visible_on_profile: true,
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post('/profile/subscriptions', {
            preserveScroll: true,
            onSuccess: () => form.reset('name', 'tag_query'),
        });
    }

    function destroy(id: number): void {
        router.delete(`/profile/subscriptions/${id}`, { preserveScroll: true });
    }
</script>

<AppHead title={$t('users.profile_subscriptions')} />

<div class="flex flex-col gap-4" data-page="profile-subscriptions">
    <h1 class="text-lg font-semibold">{$t('users.profile_subscriptions')}</h1>

    <form
        class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto_auto] sm:items-end"
        onsubmit={submit}
    >
        <div class="grid gap-1">
            <label class="text-xs" for="sub-name">
                {$t('users.subscription_name')}
            </label>
            <Input
                id="sub-name"
                bind:value={form.name}
                placeholder="1girl solo"
            />
            <InputError message={form.errors.name} />
        </div>

        <div class="grid gap-1">
            <label class="text-xs" for="sub-query">
                {$t('users.tag_query')}
            </label>
            <Input
                id="sub-query"
                bind:value={form.tag_query}
                placeholder="1girl -comic"
            />
            <InputError message={form.errors.tag_query} />
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" bind:checked={form.is_visible_on_profile} />
            {$t('users.visible_on_profile')}
        </label>

        <Button
            type="submit"
            loading={form.processing}
            disabled={form.name === '' || form.tag_query === ''}
        >
            {$t('users.add_subscription')}
        </Button>
    </form>

    {#if subscriptions.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">
                            {$t('users.subscription_name')}
                        </th>
                        <th class="p-2 font-medium">{$t('users.tag_query')}</th>
                        <th class="p-2 font-medium">
                            {$t('users.visible_on_profile')}
                        </th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each subscriptions as subscription (subscription.id)}
                        <tr class="border-t">
                            <td class="p-2">{subscription.name}</td>
                            <td class="p-2 font-mono text-xs">
                                {subscription.tag_query}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {subscription.is_visible_on_profile ? '✓' : '—'}
                            </td>
                            <td class="p-2 text-right">
                                {#if can.update}
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onclick={() => destroy(subscription.id)}
                                    >
                                        {$t('common.delete')}
                                    </Button>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
