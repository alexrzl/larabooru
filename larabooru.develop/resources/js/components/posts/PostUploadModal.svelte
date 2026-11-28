<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import UploadZone from '@/components/posts/UploadZone.svelte';
    import { TagInput, TagResolutionHint } from '@/components/tags';
    import { Input } from '@/components/ui/input';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /**
     * Модальная форма загрузки поста (`/posts?modal=create`): две колонки —
     * файл слева, метаданные справа (макет `docs/design/modals/03-post-upload.png`).
     * Файл уходит `forceFormData`, обработка продолжается в очереди.
     */
    let {
        limits,
        extensions,
    }: {
        limits: { image: string; video: string };
        extensions: { image: string[]; video: string[] };
    } = $props();

    const form = useForm({
        file: null as File | null,
        tags: '',
        source: '',
        rating: 'safe',
        visibility: 'public',
    });

    const accept = $derived(
        [...extensions.image, ...extensions.video]
            .map((extension) => `.${extension}`)
            .join(','),
    );

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/posts', { forceFormData: true, preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={$t('posts.upload_title')}
    subtitle={$t('posts.upload_modal_hint')}
    size="xl"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('posts.upload_title')}
    formId="post-upload-form"
>
    <form
        id="post-upload-form"
        class="grid items-start gap-5 sm:grid-cols-[1.05fr_1fr]"
        onsubmit={submit}
    >
        <div class="grid gap-3">
            <UploadZone
                {accept}
                onFile={(file) => {
                    form.file = file;
                }}
            />

            <p class="text-muted-foreground text-xs">
                {$t('posts.upload_limits', {
                    image: limits.image,
                    video: limits.video,
                })}
            </p>

            {#if form.errors.file}
                <p class="text-destructive text-xs">{form.errors.file}</p>
            {/if}
        </div>

        <div class="grid gap-4">
            <FormField
                label={$t('common.tags')}
                for="post-tags"
                required
                error={form.errors.tags}
            >
                <TagInput
                    id="post-tags"
                    bind:value={form.tags}
                    placeholder={$t('posts.tags_placeholder')}
                />
                <TagResolutionHint tags={form.tags} />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label={$t('posts.rating')}
                    for="post-rating"
                    error={form.errors.rating}
                >
                    <Select bind:value={form.rating} disabled={form.processing}>
                        <SelectTrigger id="post-rating" class="w-full">
                            {form.rating}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="safe">safe</SelectItem>
                            <SelectItem value="questionable">
                                questionable
                            </SelectItem>
                            <SelectItem value="explicit">explicit</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField
                    label={$t('common.visibility')}
                    for="post-visibility"
                    error={form.errors.visibility}
                >
                    <Select
                        bind:value={form.visibility}
                        disabled={form.processing}
                    >
                        <SelectTrigger id="post-visibility" class="w-full">
                            {form.visibility}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="public">public</SelectItem>
                            <SelectItem value="unlisted">unlisted</SelectItem>
                            <SelectItem value="private">private</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>
            </div>

            <FormField
                label={$t('posts.source')}
                for="post-source"
                error={form.errors.source}
            >
                <Input
                    id="post-source"
                    bind:value={form.source}
                    type="url"
                    placeholder="https://"
                    disabled={form.processing}
                />
            </FormField>
        </div>
    </form>
</EntityModal>
