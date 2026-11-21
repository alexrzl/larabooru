<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
    import { t } from '@/stores/locale';
    import type { TagCategory } from '@/types/tag';

    /** Props — `Tags/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.4). */
    interface Props {
        tag: {
            id: number;
            name: string;
            slug: string;
            category: TagCategory;
            post_count: number;
            safe_post_count: number;
            is_ambiguous: boolean;
        };
        categories: { value: string; label: string }[];
        can: { edit: boolean };
    }

    let { tag, categories, can }: Props = $props();

    const form = useForm(untrack(() => ({
        name: tag.name,
        category: tag.category,
        is_ambiguous: tag.is_ambiguous,
    })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch(`/tags/${tag.slug}`);
    }
</script>

<AppHead title={$t('common.edit')} />

<form class="mx-auto flex max-w-xl flex-col gap-5" onsubmit={submit} data-page="tags-edit">
    <h1 class="text-lg font-semibold">
        {$t('common.edit')}: <span class="font-mono">{tag.name}</span>
    </h1>

    <div class="grid gap-2">
        <label class="text-sm" for="tag-name">{$t('common.tags')}</label>
        <Input id="tag-name" bind:value={form.name} disabled={!can.edit} />
        <InputError message={form.errors.name} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="tag-category-edit">{$t('common.tag_category.general')}</label>
        <Select bind:value={form.category} disabled={!can.edit}>
            <SelectTrigger id="tag-category-edit" class="w-full">
                {categories.find((item) => item.value === form.category)?.label ?? form.category}
            </SelectTrigger>
            <SelectContent>
                {#each categories as item (item.value)}
                    <SelectItem value={item.value}>{item.label}</SelectItem>
                {/each}
            </SelectContent>
        </Select>
        <InputError message={form.errors.category} />
    </div>

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" bind:checked={form.is_ambiguous} disabled={!can.edit} />
        {$t('common.is_ambiguous')}
    </label>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.edit}>
            {$t('common.save')}
        </Button>
    </div>
</form>