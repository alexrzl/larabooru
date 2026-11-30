<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import InputError from '@/components/InputError.svelte';
    import { UserAvatar } from '@/components/users';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { formatDate, formatDateTime } from '@/lib/datetime';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { t } from '@/stores/locale';

    /**
     * Модальное окно пользователя в админке (`/admin/users`, кнопка «Подробнее»).
     *
     * Раньше «Подробнее» уводила на `/admin/users/{id}` — окно не открывалось.
     * Здесь — карточка пользователя и, при праве `users.role.update`, смена роли.
     * Бан остаётся на странице пользователя (там история банов).
     */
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

    let {
        user,
        roles,
        canUpdateRole = false,
        canBan = false,
        onclose,
    }: {
        user: AdminUser;
        roles: string[];
        canUpdateRole?: boolean;
        canBan?: boolean;
        onclose: () => void;
    } = $props();

    // svelte-ignore state_referenced_locally
    const roleForm = useForm({ role: untrack(() => user.roles[0] ?? 'user') });
    // svelte-ignore state_referenced_locally
    const banForm = useForm({
        user_id: untrack(() => user.id),
        reason: '',
        expires_at: '',
    });

    function ban(): void {
        banForm.post('/admin/bans', { preserveScroll: true });
    }

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        if (!canUpdateRole) {
            onclose();

            return;
        }

        roleForm.patch(`/admin/users/${user.id}/role`, {
            preserveScroll: true,
            preserveState: true,
        });
    }
</script>

<EntityModal
    open={true}
    {onclose}
    title={user.name}
    subtitle={`@${user.handle}`}
    size="md"
    processing={roleForm.processing || banForm.processing}
    dirty={canUpdateRole && (roleForm.isDirty || banForm.isDirty)}
    submitLabel={canUpdateRole ? $t('users.change_role') : $t('common.close')}
    formId="user-modal-form"
    errors={{ ...roleForm.errors, ...banForm.errors }}
>
    <form id="user-modal-form" class="grid gap-4" onsubmit={submit}>
        <div class="flex items-center gap-3">
            <UserAvatar name={user.name} src={user.avatar} size="lg" />
            <div class="grid gap-0.5 text-sm">
                <span class="font-medium">{user.name}</span>
                <span class="text-muted-foreground font-mono text-xs">
                    @{user.handle}
                </span>
                <span class="text-muted-foreground text-xs">{user.email}</span>
            </div>
        </div>

        <dl class="grid gap-1 text-sm">
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('common.roles')}:</dt>
                <dd>{user.roles.join(', ') || '—'}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('users.status')}:</dt>
                <dd>
                    {user.is_banned
                        ? $t('users.status_banned')
                        : $t('users.status_active')}
                    {#if user.banned_until}
                        <span class="text-muted-foreground text-xs">
                            ({formatDateTime(user.banned_until)})
                        </span>
                    {/if}
                </dd>
            </div>
            {#if user.created_at}
                <div class="flex gap-2">
                    <dt class="text-muted-foreground">
                        {$t('common.registered_at')}:
                    </dt>
                    <dd>{formatDate(user.created_at)}</dd>
                </div>
            {/if}
            {#if user.bio}
                <div class="flex gap-2">
                    <dt class="text-muted-foreground">{$t('users.bio')}:</dt>
                    <dd class="whitespace-pre-line">{user.bio}</dd>
                </div>
            {/if}
        </dl>

        {#if canUpdateRole}
            <section
                class="flex flex-wrap items-end gap-2 rounded-lg border p-3"
            >
                <div class="grid gap-1">
                    <span class="text-xs">{$t('common.role')}</span>
                    <Select bind:value={roleForm.role}>
                        <SelectTrigger class="w-48">
                            {roleForm.role}
                        </SelectTrigger>
                        <SelectContent>
                            {#each roles as role (role)}
                                <SelectItem value={role}>{role}</SelectItem>
                            {/each}
                        </SelectContent>
                    </Select>
                </div>
                <InputError message={roleForm.errors.role} />
            </section>
        {/if}

        {#if canBan && !user.is_banned}
            <section class="grid gap-2 rounded-lg border p-3">
                <span class="text-sm font-semibold">
                    {$t('admin.ban_user')}
                </span>
                <div class="grid gap-1">
                    <label class="text-xs" for="user-modal-ban-reason">
                        {$t('common.reason')}
                    </label>
                    <Input
                        id="user-modal-ban-reason"
                        bind:value={banForm.reason}
                        disabled={banForm.processing}
                    />
                    <InputError message={banForm.errors.reason} />
                </div>
                <div class="grid gap-1">
                    <label class="text-xs" for="user-modal-ban-expires">
                        {$t('admin.expires_at')}
                    </label>
                    <input
                        id="user-modal-ban-expires"
                        type="datetime-local"
                        bind:value={banForm.expires_at}
                        disabled={banForm.processing}
                        class="border-input h-11 w-fit rounded-md border bg-transparent px-3 text-sm"
                    />
                    <InputError message={banForm.errors.expires_at} />
                </div>
                <Button
                    type="button"
                    variant="destructive"
                    class="w-fit"
                    loading={banForm.processing}
                    onclick={ban}
                >
                    {$t('admin.ban_user')}
                </Button>
            </section>
        {/if}
    </form>
</EntityModal>
