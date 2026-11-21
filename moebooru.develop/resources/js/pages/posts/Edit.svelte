<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { TagInput } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
    import { t } from '@/stores/locale';
    import type { TagCategory } from '@/types/tag';

    /** Props — `Posts/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.3). */
    interface Props {
        post: {
            ulid: string;
            preview_url: string | null;
            rating: string;
            source: string | null;
            status: string;
            visibility: string;
            parent_id: number | null;
            /** В полном `PostDetailResource` теги — объекты с категориями. */
            tags: { name: string; category: TagCategory; post_count: number }[];
        };
        can: {
            edit: boolean;
            delete: boolean;
            vote: boolean;
            favorite: boolean;
            flag: boolean;
            comment: boolean;
            add_note: boolean;
        };
    }

    let { post, can }: Props = $props();

    const form = useForm(untrack(() => ({
        source: post.source ?? '',
        rating: post.rating,
        visibility: post.visibility,
        tags: post.tags.map((tag) => tag.name).join(' '),
        parent_id: post.parent_id,
    })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.put(`/posts/${post.ulid}`, { preserveScroll: true });
    }

    function destroy(): void {
        form.delete(`/posts/${post.ulid}`);
    }
</script>

<AppHead title={$t('common.edit')} />

<form class="mx-auto flex max-w-2xl flex-col gap-6" onsubmit={submit} data-page="posts-edit">
    <h1 class="text-lg font-semibold">{$t('common.edit')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="edit-tags">{$t('common.tags')}</label>
        <TagInput id="edit-tags" bind:value={form.tags} placeholder={$t('common.tags_placeholder')} />
        <InputError message={form.errors.tags} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="edit-source">{$t('common.source')}</label>
        <Input id="edit-source" bind:value={form.source} type="url" placeholder="https://" />
        <InputError message={form.errors.source} />
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2">
            <label class="text-sm" for="edit-rating">{$t('common.rating')}</label>
            <Select bind:value={form.rating} disabled={!can.edit}>
                <SelectTrigger id="edit-rating" class="w-full">{form.rating}</SelectTrigger>
                <SelectContent>
                    <SelectItem value="safe">safe</SelectItem>
                    <SelectItem value="questionable">questionable</SelectItem>
                    <SelectItem value="explicit">explicit</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.rating} />
        </div>

        <div class="grid gap-2">
            <label class="text-sm" for="edit-visibility">{$t('common.visibility')}</label>
            <Select bind:value={form.visibility} disabled={!can.edit}>
                <SelectTrigger id="edit-visibility" class="w-full">{form.visibility}</SelectTrigger>
                <SelectContent>
                    <SelectItem value="public">public</SelectItem>
                    <SelectItem value="unlisted">unlisted</SelectItem>
                    <SelectItem value="private">private</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.visibility} />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <Button type="submit" loading={form.processing} disabled={!can.edit}>
            {$t('common.save')}
        </Button>

        {#if can.delete}
            <Button type="button" variant="destructive" onclick={destroy} disabled={form.processing}>
                {$t('common.delete')}
            </Button>
        {/if}
    </div>
</form>
