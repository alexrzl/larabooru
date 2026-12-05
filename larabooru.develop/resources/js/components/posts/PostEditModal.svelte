<script lang="ts">
    import { router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { toast } from 'svelte-sonner';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import ConfirmDialog from '@/components/modals/ConfirmDialog.svelte';
    import DeletePostDialog from '@/components/posts/DeletePostDialog.svelte';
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
    import {
        Tabs,
        TabsContent,
        TabsList,
        TabsTrigger,
    } from '@/components/ui/tabs';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { TagCategory } from '@/types/tag';
    import type {
        DeletePostPayload,
        RailPoolChip,
        RailThumb,
    } from '@/types/post-rail';

    /**
     * Модальная форма редактирования поста (`/posts/{ulid}?modal=edit`):
     * табы «Основное» и «Теги» (макет `docs/design/modals/04-post-edit.png`).
     * Удаление — отдельное подтверждение в футере.
     *
     * Табы — на `ui/tabs` (bits-ui): `role="tablist"`/`tab`/`tabpanel`,
     * `aria-selected` и стрелки клавиатурой (F16). Ошибки 403/419/5xx
     * показываются тостом, а подтверждение удаления закрывается в `onFinish`,
     * иначе диалог «появлялся снова» после неудачного удаления.
     */
    type Post = {
        ulid: string;
        rating: string;
        source: string | null;
        visibility: string;
        parent_id: number | null;
        tags: { name: string; category: TagCategory; post_count: number }[];
    };

    let {
        post,
        can,
        childCount = 0,
        children = [],
        pools = [],
    }: {
        post: Post;
        can: { edit: boolean; delete: boolean };
        /**
         * Волна 11: число дочерних постов (`kinship.children_total` на странице).
         * Удаление отсоединяет их, поэтому подтверждение предупреждает заранее.
         */
        childCount?: number;
        /** Волна 20: дети (до 12) для выбора нового родителя. */
        children?: RailThumb[];
        /** Волна 20: пулы поста для выбора «оставить / очистить / удалить». */
        pools?: RailPoolChip[];
    } = $props();

    // svelte-ignore state_referenced_locally
    const form = useForm(
        untrack(() => ({
            source: post.source ?? '',
            rating: post.rating,
            visibility: post.visibility,
            parent_id: post.parent_id === null ? '' : String(post.parent_id),
            tags: post.tags.map((tag) => tag.name).join(' '),
        })),
    );

    let tab = $state('basic');
    let confirmDelete = $state(false);
    let deleting = $state(false);

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.patch(`/posts/${post.ulid}`, {
            preserveScroll: true,
            onHttpException: () => {
                toast.error($t('common.request_failed'));
            },
        });
    }

    function destroy(payload: DeletePostPayload): void {
        if (deleting) {
            return;
        }

        deleting = true;

        router.delete(`/posts/${post.ulid}`, {
            data: payload,
            preserveScroll: true,
            onError: (errors) => {
                toast.error(
                    Object.values(errors)[0] ?? $t('common.request_failed'),
                );
            },
            onHttpException: () => {
                toast.error($t('common.request_failed'));
            },
            onFinish: () => {
                deleting = false;
                // Подтверждение не должно висеть после неудачного удаления.
                confirmDelete = false;
            },
        });
    }

    function destroyKeepingChildren(): void {
        destroy({
            family_action: 'keep',
            new_parent_ulid: null,
            pool_actions: [],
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
    errors={form.errors}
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

    <form id="post-edit-form" class="grid gap-4" onsubmit={submit}>
        <Tabs bind:value={tab}>
            <TabsList
                class="w-full justify-start gap-3 rounded-none border-b bg-transparent p-0"
            >
                <TabsTrigger
                    value="basic"
                    class="rounded-none border-b-2 border-transparent bg-transparent px-1 pb-2 shadow-none data-[state=active]:border-foreground data-[state=active]:bg-transparent data-[state=active]:shadow-none"
                >
                    {$t('posts.tab_basic')}
                </TabsTrigger>
                <TabsTrigger
                    value="tags"
                    class="rounded-none border-b-2 border-transparent bg-transparent px-1 pb-2 shadow-none data-[state=active]:border-foreground data-[state=active]:bg-transparent data-[state=active]:shadow-none"
                >
                    {$t('common.tags')}
                </TabsTrigger>
            </TabsList>

            <TabsContent value="basic" class="grid gap-4">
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

                <!-- Волна 10: связь «родитель/дочерние». Идёт как id или ULID,
                     сервер нормализует; пусто — связи нет. -->
                <FormField
                    label={$t('posts.parent_post_field')}
                    for="edit-parent"
                    hint={$t('posts.parent_post_hint')}
                    error={form.errors.parent_id}
                >
                    <Input
                        id="edit-parent"
                        bind:value={form.parent_id}
                        disabled={form.processing}
                        autocomplete="off"
                        placeholder={$t('posts.parent_post_hint')}
                    />
                </FormField>
            </TabsContent>

            <TabsContent value="tags">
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
            </TabsContent>
        </Tabs>
    </form>
</EntityModal>

{#if childCount > 0 || pools.length > 0}
    <DeletePostDialog
        open={confirmDelete}
        {children}
        {childCount}
        {pools}
        processing={deleting}
        onconfirm={destroy}
        oncancel={() => (confirmDelete = false)}
    />
{:else}
    <ConfirmDialog
        open={confirmDelete}
        title={$t('common.delete')}
        description={$t('posts.delete_confirm')}
        confirmLabel={$t('common.delete')}
        processing={deleting}
        oncancel={() => (confirmDelete = false)}
        onconfirm={destroyKeepingChildren}
    />
{/if}
