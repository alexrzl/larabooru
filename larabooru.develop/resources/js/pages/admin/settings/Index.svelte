<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    type Settings = {
        per_page: number;
        default_image_size: string;
        show_samples: boolean;
        hide_ads: boolean;
        receive_dmails: boolean;
        comment_filter: string | null;
    };

    /** Props — `Admin/Settings/Index` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        settings: Settings;
        platform: {
            app_name: string;
            image_limit: string;
            video_limit: string;
            queue: string;
            broadcast: string;
        };
        platform_settings: {
            home_mode: string;
            sidebar_tags_popular: boolean;
            media_preview_size: number;
            media_preview_square: boolean;
            media_full_quality: number;
            media_full_formats: string[];
            media_video_formats: string[];
            media_keep_original_images: boolean;
            media_keep_original_videos: boolean;
            media_image_limit: string;
            media_video_limit: string;
        };
        can: { update: boolean };
    }

    let { settings, platform, platform_settings, can }: Props = $props();

    /**
     * V12.4: одна форма и одна кнопка «Сохранить» на всю страницу.
     *
     * Раньше на странице было две независимые формы со своими кнопками:
     * правка в первой терялась, если сохранить вторую. Теперь личные настройки
     * и настройки платформы уходят одним запросом `PATCH /admin/settings/all`.
     */
    const form = useForm(
        untrack(() => ({
            // Личные настройки.
            per_page: settings.per_page,
            default_image_size: settings.default_image_size,
            show_samples: settings.show_samples,
            hide_ads: settings.hide_ads,
            receive_dmails: settings.receive_dmails,
            comment_filter: settings.comment_filter ?? '',
            // Платформа и медиа.
            home_mode: platform_settings.home_mode,
            sidebar_tags_popular: platform_settings.sidebar_tags_popular,
            media_preview_size: platform_settings.media_preview_size,
            media_preview_square: platform_settings.media_preview_square,
            media_full_quality: platform_settings.media_full_quality,
            media_full_formats: [...platform_settings.media_full_formats],
            media_video_formats: [...platform_settings.media_video_formats],
            media_keep_original_images:
                platform_settings.media_keep_original_images,
            media_keep_original_videos:
                platform_settings.media_keep_original_videos,
            media_image_limit: platform_settings.media_image_limit,
            media_video_limit: platform_settings.media_video_limit,
        })),
    );

    const imageFormatOptions = ['png', 'jpg', 'webp', 'gif'];
    const videoFormatOptions = ['webm', 'mp4', 'mov', 'mkv'];

    /** Подписи размеров изображения: сырые `sample/preview/original` не показываем. */
    const mediaSizeLabels: Record<string, string> = $derived({
        sample: $t('admin.media_size.sample'),
        preview: $t('admin.media_size.preview'),
        original: $t('admin.media_size.original'),
    });

    /** Мультивыбор форматов: чекбокс добавляет/убирает значение из массива формы. */
    function toggleFormat(
        field: 'media_full_formats' | 'media_video_formats',
        value: string,
    ): void {
        const current = form[field];

        form[field] = current.includes(value)
            ? current.filter((item) => item !== value)
            : [...current, value];
    }

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch('/admin/settings/all', { preserveScroll: true });
    }
</script>

<AppHead title={$t('common.settings')} />

<div class="flex flex-col gap-5" data-page="admin-settings-index">
    <h1 class="text-lg font-semibold">{$t('common.settings')}</h1>

    <form class="flex max-w-2xl flex-col gap-6" onsubmit={submit}>
        <section class="grid gap-3">
            <h2 class="font-semibold">{$t('admin.account_settings')}</h2>

            <div class="grid gap-2 sm:grid-cols-2">
                <div class="grid min-w-0 gap-1">
                    <label class="text-sm" for="settings-per-page">
                        {$t('admin.per_page')}
                    </label>
                    <Input
                        id="settings-per-page"
                        type="number"
                        min="10"
                        max="100"
                        bind:value={form.per_page}
                        disabled={!can.update}
                    />
                    <InputError message={form.errors.per_page} />
                </div>

                <div class="grid min-w-0 gap-1">
                    <label class="text-sm" for="settings-image-size">
                        {$t('admin.default_image_size')}
                    </label>
                    <Select
                        bind:value={form.default_image_size}
                        disabled={!can.update}
                    >
                        <SelectTrigger id="settings-image-size" class="w-full">
                            {mediaSizeLabels[form.default_image_size] ??
                                form.default_image_size}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="sample">
                                {$t('admin.media_size.sample')}
                            </SelectItem>
                            <SelectItem value="preview">
                                {$t('admin.media_size.preview')}
                            </SelectItem>
                            <SelectItem value="original">
                                {$t('admin.media_size.original')}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.default_image_size} />
                </div>
            </div>

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="settings-show-samples"
                        bind:checked={form.show_samples}
                        disabled={!can.update}
                    />
                    <label for="settings-show-samples" class="text-sm">
                        {$t('admin.show_samples')}
                    </label>
                </div>
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="settings-hide-ads"
                        bind:checked={form.hide_ads}
                        disabled={!can.update}
                    />
                    <label for="settings-hide-ads" class="text-sm">
                        {$t('admin.hide_ads')}
                    </label>
                </div>
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="settings-receive-dmails"
                        bind:checked={form.receive_dmails}
                        disabled={!can.update}
                    />
                    <label for="settings-receive-dmails" class="text-sm">
                        {$t('admin.receive_dmails')}
                    </label>
                </div>
            </div>

            <div class="grid gap-2">
                <label class="text-sm" for="settings-comment-filter">
                    {$t('admin.comment_filter')}
                </label>
                <Textarea
                    id="settings-comment-filter"
                    bind:value={form.comment_filter}
                    rows={3}
                    disabled={!can.update}
                />
                <InputError message={form.errors.comment_filter} />
            </div>
        </section>

        <section class="grid gap-3">
            <h2 class="font-semibold">{$t('admin.platform_settings')}</h2>

            <div class="grid min-w-0 gap-1">
                <label class="text-sm" for="home-mode">
                    {$t('admin.home_mode')}
                </label>
                <Select bind:value={form.home_mode} disabled={!can.update}>
                    <SelectTrigger id="home-mode" class="w-full">
                        {form.home_mode === 'counter'
                            ? $t('admin.home_mode_counter')
                            : $t('admin.home_mode_latest')}
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="latest">
                            {$t('admin.home_mode_latest')}
                        </SelectItem>
                        <SelectItem value="counter">
                            {$t('admin.home_mode_counter')}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p class="text-muted-foreground text-xs">
                    {$t('admin.home_mode_hint')}
                </p>
                <InputError message={form.errors.home_mode} />
            </div>

            <div class="flex items-center gap-2">
                <Checkbox
                    id="sidebar-tags-popular"
                    bind:checked={form.sidebar_tags_popular}
                    disabled={!can.update}
                />
                <label for="sidebar-tags-popular" class="text-sm">
                    {$t('admin.sidebar_tags_popular')}
                </label>
            </div>
        </section>

        <section class="grid gap-3">
            <h2 class="font-semibold">{$t('admin.media_settings')}</h2>

            <div class="grid min-w-0 gap-3 sm:grid-cols-2 sm:items-end">
                <div class="grid min-w-0 content-end gap-1">
                    <label class="text-sm" for="media-preview-size">
                        {$t('admin.media_preview_size')}
                    </label>
                    <Input
                        id="media-preview-size"
                        type="number"
                        min={100}
                        max={800}
                        step={10}
                        bind:value={form.media_preview_size}
                        disabled={!can.update}
                    />
                    <InputError message={form.errors.media_preview_size} />
                </div>

                <div class="grid min-w-0 content-end gap-1">
                    <label class="text-sm" for="media-full-quality">
                        {$t('admin.media_full_quality')}
                    </label>
                    <Input
                        id="media-full-quality"
                        type="number"
                        min={40}
                        max={100}
                        step={1}
                        bind:value={form.media_full_quality}
                        disabled={!can.update}
                    />
                    <InputError message={form.errors.media_full_quality} />
                </div>
            </div>

            <div class="grid min-w-0 gap-3 sm:grid-cols-2 sm:items-end">
                <div class="grid min-w-0 content-end gap-1">
                    <label class="text-sm" for="media-image-limit">
                        {$t('admin.media_image_limit')}
                    </label>
                    <Input
                        id="media-image-limit"
                        type="text"
                        placeholder="50M"
                        bind:value={form.media_image_limit}
                        disabled={!can.update}
                    />
                    <InputError message={form.errors.media_image_limit} />
                </div>

                <div class="grid min-w-0 content-end gap-1">
                    <label class="text-sm" for="media-video-limit">
                        {$t('admin.media_video_limit')}
                    </label>
                    <Input
                        id="media-video-limit"
                        type="text"
                        placeholder="500M"
                        bind:value={form.media_video_limit}
                        disabled={!can.update}
                    />
                    <InputError message={form.errors.media_video_limit} />
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Checkbox
                    id="media-preview-square"
                    bind:checked={form.media_preview_square}
                    disabled={!can.update}
                />
                <label for="media-preview-square" class="text-sm">
                    {$t('admin.media_preview_square')}
                </label>
            </div>

            <div class="grid gap-1 text-sm">
                <span class="text-muted-foreground">
                    {$t('admin.media_full_formats')}
                </span>
                <div class="flex flex-wrap gap-3">
                    {#each imageFormatOptions as format (format)}
                        <div class="flex items-center gap-2">
                            <Checkbox
                                id={`media-full-format-${format}`}
                                checked={form.media_full_formats.includes(
                                    format,
                                )}
                                disabled={!can.update}
                                onclick={() =>
                                    toggleFormat('media_full_formats', format)}
                            />
                            <label
                                for={`media-full-format-${format}`}
                                class="text-sm"
                            >
                                {format}
                            </label>
                        </div>
                    {/each}
                </div>
                <InputError message={form.errors.media_full_formats} />
            </div>

            <div class="grid gap-1 text-sm">
                <span class="text-muted-foreground">
                    {$t('admin.media_video_formats')}
                </span>
                <div class="flex flex-wrap gap-3">
                    {#each videoFormatOptions as format (format)}
                        <div class="flex items-center gap-2">
                            <Checkbox
                                id={`media-video-format-${format}`}
                                checked={form.media_video_formats.includes(
                                    format,
                                )}
                                disabled={!can.update}
                                onclick={() =>
                                    toggleFormat('media_video_formats', format)}
                            />
                            <label
                                for={`media-video-format-${format}`}
                                class="text-sm"
                            >
                                {format}
                            </label>
                        </div>
                    {/each}
                </div>
                <InputError message={form.errors.media_video_formats} />
            </div>

            <div class="flex items-center gap-2">
                <Checkbox
                    id="media-keep-original-images"
                    bind:checked={form.media_keep_original_images}
                    disabled={!can.update}
                />
                <label for="media-keep-original-images" class="text-sm">
                    {$t('admin.media_keep_original_images')}
                </label>
            </div>

            <div class="flex items-center gap-2">
                <Checkbox
                    id="media-keep-original-videos"
                    bind:checked={form.media_keep_original_videos}
                    disabled={!can.update}
                />
                <label for="media-keep-original-videos" class="text-sm">
                    {$t('admin.media_keep_original_videos')}
                </label>
            </div>
        </section>

        <div>
            <Button
                type="submit"
                loading={form.processing}
                disabled={!can.update}
            >
                {$t('common.save')}
            </Button>
        </div>
    </form>

    <section class="grid gap-1 text-sm">
        <h2 class="font-semibold">{$t('admin.platform')}</h2>
        <dl class="text-muted-foreground flex flex-wrap gap-x-6 gap-y-1">
            <div>
                {$t('admin.app_name')}:
                <span class="text-foreground">{platform.app_name}</span>
            </div>
            <div>
                {$t('admin.queue_driver')}:
                <span class="text-foreground">{platform.queue}</span>
            </div>
            <div>
                {$t('admin.broadcast_driver')}:
                <span class="text-foreground">{platform.broadcast}</span>
            </div>
        </dl>
    </section>
</div>
