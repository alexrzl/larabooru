<script lang="ts">
    import { router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import ConfirmDialog from '@/components/modals/ConfirmDialog.svelte';
    import { FormField } from '@/components/forms';
    import { TagInput, TagResolutionHint } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { TagCategory } from '@/types/tag';

    /**
     * Модальная форма редактирования поста (`/posts/{ulid}?modal=edit`):
     * табы «Основное» и «Теги» (макет `docs/design/modals/04-post-edit.png`).
     * Удаление — отдельное подтверждение в футере.
     */
    type Post = {
        ulid: string;
        rating: string;
        source: string | null;
        visibility: string;
        tags: { name: string; category: TagCategory; post_count: number }[];
    };

    let { post, can }: { post: Post; can: { edit: boolean; delete: boolean } } =
        $props();

    // svelte-ignore state_referenced_locally
    const form = useForm(
        untrack(() => ({
            source: post.source ?? '',
            rating: post.rating,
            visibility: post.visibility,
            tags: post.tags.map((tag) => tag.name).join(' '),
        })),
    );

    let tab = $state<'basic' | 'tags'>('basic');
    let confirmDelete = $state(false);
    let deleting = $state(false);

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch(`/posts/${post.ulid}`, { preserveScroll: true });
    }

    function destroy(): void {
        if (deleting) {
            return;
        }

        deleting = true;
        router.delete(`/posts/${post.ulid}`, {
            preserveScroll: true,
            onFinish: () => (deleting = false),
        });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={`${$t('common.edit')}: ${post.ulid.slice(0, 10)}…`}
    subtitle={$t('posts.edit_modal_hint')}
    size="xl"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('common.save')}
    formId="post-edit-form"
>
    {#snippet danger()}
        {#if can.delete}
            <Button
                type="button"
                variant="ghost"
                class="text-destructive"
                disabled={form.processing || deleting}
                onclick={() => (confirmDelete = true)}
            >
                {$t('common.delete')}
            </Button>
        {/if}
    {/snippet}

    <div class="grid gap-4">
        <div class="flex gap-4 border-b">
            <button
                type="button"
                class="border-b-2 px-1 pb-2 text-sm font-medium {tab === 'basic'
                    ? 'border-foreground'
                    : 'text-muted-foreground border-transparent'}"
                onclick={() => (tab = 'basic')}
            >
                {$t('posts.tab_basic')}
            </button>
            <button
                type="button"
                class="border-b-2 px-1 pb-2 text-sm font-medium {tab === 'tags'
                    ? 'border-foreground'
                    : 'text-muted-foreground border-transparent'}"
                onclick={() => (tab = 'tags')}
            >
                {$t('common.tags')}
            </button>
        </div>

        <form id="post-edit-form" class="grid gap-4" onsubmit={submit}>
            {#if tab === 'basic'}
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label={$t('posts.rating')}
                        for="edit-rating"
                        error={form.errors.rating}
                    >
                        <Select
                            bind:value={form.rating}
                            disabled={form.processing}
                        >
                            <SelectTrigger id="edit-rating" class="w-full">
                                {form.rating}
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="safe">safe</SelectItem>
                                <SelectItem value="questionable">
                                    questionable
                                </SelectItem>
                                <SelectItem value="explicit">
                                    explicit
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        label={$t('common.visibility')}
                        for="edit-visibility"
                        error={form.errors.visibility}
                    >
                        <Select
                            bind:value={form.visibility}
                            disabled={form.processing}
                        >
                            <SelectTrigger id="edit-visibility" class="w-full">
                                {form.visibility}
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="public">public</SelectItem>
                                <SelectItem value="unlisted">
                                    unlisted
                                </SelectItem>
                                <SelectItem value="private">private</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                </div>

                <FormField
                    label={$t('posts.source')}
                    for="edit-source"
                    error={form.errors.source}
                >
                    <Input
                        id="edit-source"
                        bind:value={form.source}
                        type="url"
                        disabled={form.processing}
                    />
                </FormField>
            {:else}
                <FormField
                    label={$t('common.tags')}
                    for="edit-tags"
                    hint={$t('posts.tags_edit_hint')}
                    error={form.errors.tags}
                >
                    <TagInput
                        id="edit-tags"
                        bind:value={form.tags}
                        placeholder={$t('posts.tags_placeholder')}
                    />
                    <TagResolutionHint tags={form.tags} />
                </FormField>
            {/if}
        </form>
    </div>
</EntityModal>

<ConfirmDialog
    open={confirmDelete}
    title={$t('common.delete')}
    description={$t('posts.delete_confirm')}
    confirmLabel={$t('common.delete')}
    processing={deleting}
    oncancel={() => (confirmDelete = false)}
    onconfirm={destroy}
/>
