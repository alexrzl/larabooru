<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { UserPicker } from '@/components/users';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /** Props — `Admin/Bans/Create` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        can?: { ban: boolean };
    }

    let { can = { ban: true } }: Props = $props();

    const form = useForm({ user_id: null as number | null, reason: '', expires_at: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/admin/bans');
    }
</script>

<AppHead title={$t('common.ban_user')} />

<form class="flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="admin-bans-create">
    <h1 class="text-lg font-semibold">{$t('common.ban_user')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="ban-user">{$t('common.admin_users')}</label>
        <UserPicker bind:value={form.user_id} placeholder={$t('common.recipient_search_placeholder')} />
        <InputError message={form.errors.user_id} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="ban-reason-create">{$t('common.reason')}</label>
        <Input id="ban-reason-create" bind:value={form.reason} />
        <InputError message={form.errors.reason} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="ban-expires-create">{$t('common.expires_at')}</label>
        <input
            id="ban-expires-create"
            type="datetime-local"
            bind:value={form.expires_at}
            class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
        />
        <p class="text-muted-foreground text-xs">{$t('common.expires_forever')} — оставьте пустым</p>
        <InputError message={form.errors.expires_at} />
    </div>

    <div>
        <Button
            type="submit"
            variant="destructive"
            loading={form.processing}
            disabled={!can.ban || form.user_id === null}
        >
            {$t('common.ban_user')}
        </Button>
    </div>
</form>