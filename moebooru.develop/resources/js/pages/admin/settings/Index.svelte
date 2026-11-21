<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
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
        can: { update: boolean };
    }

    let { settings, platform, can }: Props = $props();

    const form = useForm(
        untrack(() => ({
            per_page: settings.per_page,
            default_image_size: settings.default_image_size,
            show_samples: settings.show_samples,
            hide_ads: settings.hide_ads,
            receive_dmails: settings.receive_dmails,
            comment_filter: settings.comment_filter ?? '',
        })),
    );

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch('/admin/settings', { preserveScroll: true });
    }
</script>

<AppHead title={$t('common.settings')} />

<div class="flex flex-col gap-5" data-page="admin-settings-index">
    <h1 class="text-lg font-semibold">{$t('common.settings')}</h1>

    <form class="flex max-w-2xl flex-col gap-4" onsubmit={submit}>
        <div class="grid gap-2 sm:grid-cols-2">
            <div class="grid gap-1">
                <label class="text-sm" for="settings-per-page">{$t('common.per_page')}</label>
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

            <div class="grid gap-1">
                <label class="text-sm" for="settings-image-size">
                    {$t('common.default_image_size')}
                </label>
                <Select bind:value={form.default_image_size} disabled={!can.update}>
                    <SelectTrigger id="settings-image-size" class="w-full">
                        {form.default_image_size}
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="sample">sample</SelectItem>
                        <SelectItem value="preview">preview</SelectItem>
                        <SelectItem value="original">original</SelectItem>
                    </SelectContent>
                </Select>
                <InputError message={form.errors.default_image_size} />
            </div>
        </div>

        <div class="grid gap-2">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" bind:checked={form.show_samples} disabled={!can.update} />
                {$t('common.show_samples')}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" bind:checked={form.hide_ads} disabled={!can.update} />
                {$t('common.hide_ads')}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" bind:checked={form.receive_dmails} disabled={!can.update} />
                {$t('common.receive_dmails')}
            </label>
        </div>

        <div class="grid gap-2">
            <label class="text-sm" for="settings-comment-filter">
                {$t('common.comment_filter')}
            </label>
            <Textarea
                id="settings-comment-filter"
                bind:value={form.comment_filter}
                rows={3}
                disabled={!can.update}
            />
            <InputError message={form.errors.comment_filter} />
        </div>

        <div>
            <Button type="submit" loading={form.processing} disabled={!can.update}>
                {$t('common.save')}
            </Button>
        </div>
    </form>

    <section class="grid gap-1 text-sm">
        <h2 class="font-semibold">{$t('common.platform')}</h2>
        <dl class="text-muted-foreground grid gap-1 sm:grid-cols-2">
            <div>{$t('common.app_name')}: <span class="text-foreground">{platform.app_name}</span></div>
            <div>{$t('common.queue_driver')}: <span class="text-foreground">{platform.queue}</span></div>
            <div>{$t('common.broadcast_driver')}: <span class="text-foreground">{platform.broadcast}</span></div>
            <div>{$t('common.image_limit')}: <span class="text-foreground">{platform.image_limit}</span></div>
            <div>{$t('common.video_limit')}: <span class="text-foreground">{platform.video_limit}</span></div>
        </dl>
    </section>
</div>