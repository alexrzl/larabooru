<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { UserAvatar } from '@/components/users';
    import { t } from '@/stores/locale';

    /** Props — `Profile/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.2). */
    interface Props {
        profile: { avatar: string | null; bio: string | null };
        user: { id: number; name: string; handle: string; email: string };
        can: { update: boolean };
    }

    let { profile, user, can }: Props = $props();

    const form = useForm(
        untrack(() => ({
            bio: profile.bio ?? '',
            handle: user.handle,
            avatar: null as File | null,
            remove_avatar: false,
        })),
    );

    function onAvatarChange(event: Event): void {
        const input = event.currentTarget as HTMLInputElement;

        form.avatar = input.files?.[0] ?? null;
    }

    /** Убрать текущий аватар: в шапке снова будет иконка пользователя. */
    function removeAvatar(): void {
        form.remove_avatar = true;
        form.patch('/profile', { preserveScroll: true });
    }

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch('/profile', { preserveScroll: true, forceFormData: true });
    }
</script>

<AppHead title={$t('users.profile_edit')} />

<form
    class="mx-auto flex max-w-xl flex-col gap-4"
    onsubmit={submit}
    data-page="profile-edit"
>
    <h1 class="text-lg font-semibold">{$t('users.profile_edit')}</h1>

    <div class="grid gap-2 sm:grid-cols-2">
        <div class="grid gap-1">
            <label class="text-sm" for="profile-name">
                {$t('common.name')}
            </label>
            <Input id="profile-name" value={user.name} disabled />
        </div>
        <div class="grid gap-1">
            <label class="text-sm" for="profile-email">
                {$t('users.email')}
            </label>
            <Input id="profile-email" value={user.email} disabled />
        </div>
    </div>

    <div class="grid gap-2">
        <span class="text-sm">{$t('users.avatar')}</span>
        <div class="flex items-center gap-3">
            <UserAvatar name={user.name} src={profile.avatar} size="lg" />
            <input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                onchange={onAvatarChange}
                disabled={!can.update}
                class="text-muted-foreground file:bg-secondary file:text-secondary-foreground hover:file:bg-secondary/80 text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-1.5 file:text-xs file:font-medium"
            />
        </div>
        <p class="text-muted-foreground text-xs">{$t('users.avatar_hint')}</p>
        <InputError message={form.errors.avatar} />
        {#if profile.avatar && can.update}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={removeAvatar}
                >
                    {$t('users.avatar_remove')}
                </Button>
            </div>
        {/if}
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="profile-handle">
            {$t('common.handle')}
        </label>
        <Input
            id="profile-handle"
            bind:value={form.handle}
            disabled={!can.update}
            class="font-mono"
        />
        <p class="text-muted-foreground text-xs">{$t('common.handle_hint')}</p>
        <InputError message={form.errors.handle} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="profile-bio">{$t('users.bio')}</label>
        <Textarea
            id="profile-bio"
            bind:value={form.bio}
            rows={5}
            disabled={!can.update}
        />
        <InputError message={form.errors.bio} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.update}>
            {$t('common.save')}
        </Button>
    </div>
</form>
