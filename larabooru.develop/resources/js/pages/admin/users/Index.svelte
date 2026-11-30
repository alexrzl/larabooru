<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import UserModal from '@/components/admin/UserModal.svelte';
    import { UserAvatar } from '@/components/users';
    import { PaginationLinks } from '@/components/ui/pagination-links';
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

    /** Props — `Admin/Users/Index` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        users: {
            data: AdminUser[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: { search: string };
        roles: string[];
        can: { ban: boolean; update_role: boolean };
    }

    let { users, filters, roles, can }: Props = $props();

    let search = $state(untrack(() => filters.search));

    /** Пользователь, открытый в модальном окне («Подробнее»). */
    let viewing = $state<AdminUser | null>(null);
</script>

<AppHead title={$t('common.admin_users')} />

<div class="flex flex-col gap-4" data-page="admin-users-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.admin_users')}
            <span class="text-muted-foreground text-sm font-normal">
                {users.meta.total}
            </span>
        </h1>

        <div class="flex flex-wrap gap-2 text-sm">
            <Link href="/admin/bans" class="hover:underline">
                {$t('common.admin_bans')}
            </Link>
            <Link href="/admin/ip-bans" class="hover:underline">
                {$t('common.admin_ip_bans')}
            </Link>
        </div>
    </header>

    <Form
        method="get"
        action="/admin/users"
        class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
    >
        <div class="grid gap-1">
            <label class="text-xs" for="admin-user-search">
                {$t('common.search')}
            </label>
            <input
                id="admin-user-search"
                name="search"
                bind:value={search}
                placeholder={$t('users.search_by_name_handle_email')}
                class="border-input h-11 rounded-md border bg-transparent px-3 text-sm"
            />
        </div>
        <button
            type="submit"
            class="bg-primary text-primary-foreground h-11 rounded-md px-4 text-sm font-medium"
        >
            {$t('common.apply')}
        </button>
    </Form>

    {#if users.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">
                            {$t('common.admin_users')}
                        </th>
                        <th class="p-2 font-medium">{$t('common.roles')}</th>
                        <th class="p-2 font-medium">{$t('common.status')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each users.data as user (user.id)}
                        <tr class="border-t">
                            <td class="p-2">
                                <div class="flex items-center gap-2">
                                    <UserAvatar
                                        name={user.name}
                                        src={user.avatar}
                                        size="sm"
                                    />
                                    <div>
                                        <Link
                                            href={`/admin/users/${user.id}`}
                                            class="hover:underline"
                                        >
                                            {user.name}
                                        </Link>
                                        <div
                                            class="text-muted-foreground font-mono text-xs"
                                        >
                                            @{user.handle} · {user.email}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted-foreground p-2">
                                {user.roles.join(', ') || '—'}
                            </td>
                            <td class="p-2">
                                {#if user.is_banned}
                                    <span class="text-destructive">
                                        {$t('users.banned')}
                                    </span>
                                {:else}
                                    {$t('admin.not_banned')}
                                {/if}
                            </td>
                            <td class="p-2 text-right">
                                <button
                                    type="button"
                                    class="text-xs underline-offset-2 hover:underline"
                                    data-test="user-details"
                                    onclick={() => (viewing = user)}
                                >
                                    {$t('common.more')}
                                </button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={users.links} />
</div>

{#if viewing}
    <UserModal
        user={viewing}
        {roles}
        canUpdateRole={can.update_role}
        canBan={can.ban}
        onclose={() => (viewing = null)}
    />
{/if}
