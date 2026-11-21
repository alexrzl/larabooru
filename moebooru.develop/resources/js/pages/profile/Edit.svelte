<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Profile/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.2). */
    interface Props {
        profile: { avatar: string | null; bio: string | null };
        user: { id: number; name: string; email: string };
        can: { update: boolean };
    }

    let { profile, user, can }: Props = $props();

    const form = useForm(untrack(() => ({ bio: profile.bio ?? '' })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch('/profile', { preserveScroll: true });
    }
</script>

<AppHead title={$t('common.profile_edit')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="profile-edit">
    <h1 class="text-lg font-semibold">{$t('common.profile_edit')}</h1>

    <div class="grid gap-2 sm:grid-cols-2">
        <div class="grid gap-1">
            <label class="text-sm" for="profile-name">{$t('common.name')}</label>
            <Input id="profile-name" value={user.name} disabled />
        </div>
        <div class="grid gap-1">
            <label class="text-sm" for="profile-email">{$t('common.email')}</label>
            <Input id="profile-email" value={user.email} disabled />
        </div>
    </div>

    <div class="grid gap-1">
        <span class="text-sm">{$t('common.avatar')}</span>
        <p class="text-muted-foreground text-xs">{$t('common.avatar_upload_later')}</p>
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="profile-bio">{$t('common.bio')}</label>
        <Textarea id="profile-bio" bind:value={form.bio} rows={5} disabled={!can.update} />
        <InputError message={form.errors.bio} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.update}>
            {$t('common.save')}
        </Button>
    </div>
</form>