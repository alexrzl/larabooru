<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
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
     * Модальная форма тега (`/tags/{slug}?modal=edit`): переименование,
     * категория и флаг неоднозначности. Переименование идёт через
     * `RenameTagAction` (алиасы и импликации обновляются на сервере).
     */
    type Tag = {
        id: number;
        name: string;
        slug: string;
        category: TagCategory;
        is_ambiguous: boolean;
        is_protected?: boolean;
    };

    let {
        tag,
        categories,
        onclose = closeModal,
    }: {
        tag: Tag;
        categories: { value: string; label: string }[];
        /** По умолчанию закрытие убирает `?modal` из URL; со списка — просто скрывает окно. */
        onclose?: () => void;
    } = $props();

    // svelte-ignore state_referenced_locally
    const form = useForm(
        untrack(() => ({
            name: tag.name,
            category: tag.category,
            is_ambiguous: tag.is_ambiguous,
            is_protected: tag.is_protected ?? false,
        })),
    );

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch(`/tags/${tag.slug}`, { preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    {onclose}
    title={`${$t('common.edit')}: ${tag.name}`}
    subtitle={$t('tags.tag_form_hint')}
    size="md"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('common.save')}
    formId="tag-form"
    errors={form.errors}
>
    <form id="tag-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.tags')}
            for="tag-name"
            required
            error={form.errors.name}
            hint={$t('tags.tag_rename_hint')}
        >
            <Input
                id="tag-name"
                bind:value={form.name}
                disabled={form.processing}
                autocomplete="off"
            />
        </FormField>

        <FormField
            label={$t('common.tag_category.general')}
            for="tag-category-edit"
            error={form.errors.category}
        >
            <Select bind:value={form.category} disabled={form.processing}>
                <SelectTrigger id="tag-category-edit" class="w-full">
                    {categories.find((item) => item.value === form.category)
                        ?.label ?? form.category}
                </SelectTrigger>
                <SelectContent>
                    {#each categories as item (item.value)}
                        <SelectItem value={item.value}>{item.label}</SelectItem>
                    {/each}
                </SelectContent>
            </Select>
        </FormField>

        <label class="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                bind:checked={form.is_ambiguous}
                disabled={form.processing}
            />
            {$t('common.is_ambiguous')}
        </label>

        <label class="flex items-start gap-2 text-sm">
            <input
                type="checkbox"
                class="mt-0.5"
                bind:checked={form.is_protected}
                disabled={form.processing}
            />
            <span>
                {$t('tags.protected')}
                <span class="text-muted-foreground block text-xs">
                    {$t('tags.protected_hint')}
                </span>
            </span>
        </label>
    </form>
</EntityModal>
