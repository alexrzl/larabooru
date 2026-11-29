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
    import { parseBytes } from '@/lib/format';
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

    /** Лимиты сервера строкой (`50M`, `500M`) → байты для проверки до отправки. */
    const maxImageBytes = $derived(parseBytes(limits.image));
    const maxVideoBytes = $derived(parseBytes(limits.video));

    /** Ошибка выбора файла (размер) или ответа сервера — озвучивается через `role="alert"`. */
    let fileError = $state<string | null>(null);

    const visibleFileError = $derived(fileError ?? form.errors.file ?? null);

    const progress = $derived(form.progress?.percentage ?? null);

    /** Подписи enum-значений: в триггере и в списке показываем перевод, не сырое значение. */
    const ratingLabels: Record<string, string> = $derived({
        safe: $t('posts.rating_values.safe'),
        questionable: $t('posts.rating_values.questionable'),
        explicit: $t('posts.rating_values.explicit'),
    });

    const visibilityLabels: Record<string, string> = $derived({
        public: $t('posts.visibility.public'),
        unlisted: $t('posts.visibility.unlisted'),
        private: $t('posts.visibility.private'),
    });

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
    errors={form.errors}
    {progress}
>
    <form
        id="post-upload-form"
        class="grid items-start gap-5 sm:grid-cols-[1.05fr_1fr]"
        onsubmit={submit}
    >
        <div class="grid gap-3">
            <UploadZone
                {accept}
                {maxImageBytes}
                {maxVideoBytes}
                errorId={visibleFileError ? 'post-file-error' : undefined}
                onError={(message) => (fileError = message)}
                onFile={(file) => {
                    fileError = null;
                    form.file = file;
                }}
            />

            <p class="text-muted-foreground text-xs">
                {$t('posts.upload_limits', {
                    image: limits.image,
                    video: limits.video,
                })}
            </p>

            {#if visibleFileError}
                <!-- Озвучивается скринридером и связан с зоной через aria-describedby. -->
                <p
                    id="post-file-error"
                    class="text-destructive text-xs"
                    role="alert"
                >
                    {visibleFileError}
                </p>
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
                            {ratingLabels[form.rating] ?? form.rating}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="safe">
                                {$t('posts.rating_values.safe')}
                            </SelectItem>
                            <SelectItem value="questionable">
                                {$t('posts.rating_values.questionable')}
                            </SelectItem>
                            <SelectItem value="explicit">
                                {$t('posts.rating_values.explicit')}
                            </SelectItem>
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
                            {visibilityLabels[form.visibility] ??
                                form.visibility}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="public">
                                {$t('posts.visibility.public')}
                            </SelectItem>
                            <SelectItem value="unlisted">
                                {$t('posts.visibility.unlisted')}
                            </SelectItem>
                            <SelectItem value="private">
                                {$t('posts.visibility.private')}
                            </SelectItem>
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
