<script lang="ts">
    import { Link, router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { UserAvatar } from '@/components/users';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { t } from '@/stores/locale';

    type AdminUser = {
        id: number;
        name: string;
        handle: string;
        email: string;
        avatar: string | null;
        bio: string | null;
        roles: string[];
        is_banned: boolean;
        banned_until: string | null;
        created_at: string | null;
    };

    type BanRow = {
        id: number;
        reason: string | null;
        expires_at: string | null;
        is_active: boolean;
        banned_by_name: string | null;
        created_at: string | null;
    };

    /** Props — `Admin/Users/Show` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        user: AdminUser;
        bans: BanRow[];
        roles: string[];
        can: { ban: boolean; update_role: boolean };
    }

    let { user, bans, roles, can }: Props = $props();

    const roleForm = useForm({ role: untrack(() => user.roles[0] ?? 'user') });
    const banForm = useForm({
        user_id: untrack(() => user.id),
        reason: '',
        expires_at: '',
    });

    function saveRole(): void {
        roleForm.patch(`/admin/users/${user.id}/role`, {
            preserveScroll: true,
        });
    }

    function banUser(event: SubmitEvent): void {
        event.preventDefault();

        banForm.post('/admin/bans', {
            preserveScroll: true,
            onSuccess: () => banForm.reset('reason', 'expires_at'),
        });
    }

    function unban(id: number): void {
        router.delete(`/admin/bans/${id}`, { preserveScroll: true });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={user.name} />

<div class="flex flex-col gap-5" data-page="admin-users-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <UserAvatar name={user.name} src={user.avatar} size="lg" />
            <div class="grid gap-1">
                <h1 class="text-lg font-semibold">{user.name}</h1>
                <p class="text-muted-foreground text-sm">
                    <span class="font-mono">@{user.handle}</span> · {user.email}
                </p>
                <p class="text-muted-foreground text-xs">
                    {$t('common.roles')}: {user.roles.join(', ') || '—'} ·
                    {user.is_banned
                        ? $t('users.banned')
                        : $t('admin.not_banned')}
                </p>
            </div>
        </div>

        <Button variant="outline" size="sm" asChild>
            {#snippet children(buttonProps)}
                <Link href="/admin/users" {...buttonProps}>
                    {$t('common.back')}
                </Link>
            {/snippet}
        </Button>
    </header>

    {#if user.bio}
        <p class="max-w-2xl text-sm whitespace-pre-line">{user.bio}</p>
    {/if}

    {#if can.update_role}
        <section class="flex flex-wrap items-end gap-2 rounded-lg border p-3">
            <div class="grid gap-1">
                <span class="text-xs">{$t('common.role')}</span>
                <Select bind:value={roleForm.role}>
                    <SelectTrigger class="w-48">{roleForm.role}</SelectTrigger>
                    <SelectContent>
                        {#each roles as role (role)}
                            <SelectItem value={role}>{role}</SelectItem>
                        {/each}
                    </SelectContent>
                </Select>
            </div>
            <Button loading={roleForm.processing} onclick={saveRole}>
                {$t('users.change_role')}
            </Button>
            <InputError message={roleForm.errors.role} />
        </section>
    {/if}

    {#if can.ban}
        <section class="grid gap-2 rounded-lg border p-3">
            <h2 class="text-sm font-semibold">{$t('admin.ban_user')}</h2>
            <form class="flex flex-wrap items-end gap-2" onsubmit={banUser}>
                <div class="grid flex-1 gap-1">
                    <label class="text-xs" for="ban-reason">
                        {$t('common.reason')}
                    </label>
                    <Input id="ban-reason" bind:value={banForm.reason} />
                    <InputError message={banForm.errors.reason} />
                </div>
                <div class="grid gap-1">
                    <label class="text-xs" for="ban-expires">
                        {$t('admin.expires_at')}
                    </label>
                    <input
                        id="ban-expires"
                        type="datetime-local"
                        bind:value={banForm.expires_at}
                        class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                    />
                    <InputError message={banForm.errors.expires_at} />
                </div>
                <Button
                    type="submit"
                    variant="destructive"
                    loading={banForm.processing}
                >
                    {$t('admin.ban_user')}
                </Button>
            </form>
        </section>
    {/if}

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('common.admin_bans')}</h2>

        {#if bans.length === 0}
            <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
        {:else}
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-2 font-medium">
                                {$t('common.reason')}
                            </th>
                            <th class="p-2 font-medium">
                                {$t('admin.expires_at')}
                            </th>
                            <th class="p-2 font-medium">
                                {$t('admin.banned_by')}
                            </th>
                            <th class="p-2 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each bans as ban (ban.id)}
                            <tr class="border-t">
                                <td class="p-2">{ban.reason ?? '—'}</td>
                                <td class="text-muted-foreground p-2">
                                    {ban.is_active
                                        ? ban.expires_at
                                            ? formatDate(ban.expires_at)
                                            : $t('admin.expires_forever')
                                        : `${formatDate(ban.expires_at)} (${$t('admin.not_banned')})`}
                                </td>
                                <td class="text-muted-foreground p-2">
                                    {ban.banned_by_name ?? '—'}
                                </td>
                                <td class="p-2 text-right">
                                    {#if can.ban && ban.is_active}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onclick={() => unban(ban.id)}
                                        >
                                            {$t('admin.unban')}
                                        </Button>
                                    {/if}
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </section>
</div>
