<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { TagPill } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Profile/Blacklist` (docs/props-contract.md; добавлена в AI-Фазе 7.2). */
    interface Props {
        tags: string[];
        can: { update: boolean };
    }

    let { tags, can }: Props = $props();

    const form = useForm(untrack(() => ({ tags: tags.join(' ') })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.put('/profile/blacklist', { preserveScroll: true });
    }
</script>

<AppHead title={$t('users.profile_blacklist')} />

<form
    class="mx-auto flex max-w-2xl flex-col gap-4"
    onsubmit={submit}
    data-page="profile-blacklist"
>
    <h1 class="text-lg font-semibold">{$t('users.profile_blacklist')}</h1>

    {#if tags.length > 0}
        <div class="flex flex-wrap gap-1" data-slot="blacklist-tags">
            {#each tags as tag (tag)}
                <TagPill name={tag} category="general" />
            {/each}
        </div>
    {/if}

    <div class="grid gap-2">
        <label class="text-sm" for="blacklist-input">{$t('common.tags')}</label>
        <Textarea
            id="blacklist-input"
            bind:value={form.tags}
            rows={3}
            placeholder="scat guro"
            disabled={!can.update}
        />
        <p class="text-muted-foreground text-xs">
            {$t('users.blacklist_hint')}
        </p>
        <InputError message={form.errors.tags} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.update}>
            {$t('common.save')}
        </Button>
    </div>
</form>
