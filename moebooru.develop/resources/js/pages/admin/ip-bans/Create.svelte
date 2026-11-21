<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /** Props — `Admin/IpBans/Create` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        can?: { ban: boolean };
    }

    let { can = { ban: true } }: Props = $props();

    const form = useForm({ ip_addr: '', reason: '', expires_at: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/admin/ip-bans');
    }
</script>

<AppHead title={$t('common.admin_ip_bans')} />

<form class="flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="admin-ip-bans-create">
    <h1 class="text-lg font-semibold">{$t('common.admin_ip_bans')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="ip-ban-addr">{$t('common.ip_addr')}</label>
        <Input id="ip-ban-addr" bind:value={form.ip_addr} placeholder="203.0.113.10" class="font-mono" />
        <InputError message={form.errors.ip_addr} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="ip-ban-reason">{$t('common.reason')}</label>
        <Input id="ip-ban-reason" bind:value={form.reason} />
        <InputError message={form.errors.reason} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="ip-ban-expires">{$t('common.expires_at')}</label>
        <input
            id="ip-ban-expires"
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
            disabled={!can.ban || form.ip_addr === ''}
        >
            {$t('common.ban_user')}
        </Button>
    </div>
</form>