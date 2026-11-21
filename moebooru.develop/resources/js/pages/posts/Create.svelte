<script module lang="ts">
    export const layout = {
        breadcrumbs: [{ title: 'Upload', href: '/posts/create' }],
    };
</script>

<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import UploadZone from '@/components/posts/UploadZone.svelte';
    import { TagInput } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
    import { t } from '@/stores/locale';

    interface Props {
        limits: { image: string; video: string };
        extensions: { image: string[]; video: string[] };
    }

    let { limits, extensions }: Props = $props();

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

<AppHead title="Upload" />

<h1 class="sr-only">Upload</h1>

<form class="mx-auto flex max-w-2xl flex-col gap-6" onsubmit={submit}>
    <UploadZone
        {accept}
        onFile={(file) => {
            form.file = file;
        }}
    />

    <p class="text-sm text-muted-foreground">
        {$t('common.upload_limits', {
            image: limits.image,
            video: limits.video,
        })}
    </p>

    <div class="grid gap-2">
        <Label for="tags">{$t('common.tags')}</Label>
        <!-- Автодополнение через `/api/v1/tags/autocomplete` (AI-Фаза 6.3; хвост 4.4). -->
        <TagInput id="tags" bind:value={form.tags} placeholder={$t('common.tags_placeholder')} />
        <InputError message={form.errors.tags} />
    </div>

    <div class="grid gap-2">
        <Label for="source">{$t('common.source')}</Label>
        <Input id="source" bind:value={form.source} type="url" placeholder="https://" />
        <InputError message={form.errors.source} />
    </div>

    <div class="grid gap-2 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="rating">{$t('common.rating')}</Label>
            <Select bind:value={form.rating}>
                <SelectTrigger id="rating" class="w-full">{form.rating}</SelectTrigger>
                <SelectContent>
                    <SelectItem value="safe">safe</SelectItem>
                    <SelectItem value="questionable">questionable</SelectItem>
                    <SelectItem value="explicit">explicit</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.rating} />
        </div>

        <div class="grid gap-2">
            <Label for="visibility">{$t('common.visibility')}</Label>
            <Select bind:value={form.visibility}>
                <SelectTrigger id="visibility" class="w-full">{form.visibility}</SelectTrigger>
                <SelectContent>
                    <SelectItem value="public">public</SelectItem>
                    <SelectItem value="unlisted">unlisted</SelectItem>
                    <SelectItem value="private">private</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.visibility} />
        </div>
    </div>

    {#if form.progress}
        <div class="h-2 w-full overflow-hidden rounded bg-muted">
            <div
                class="h-full bg-primary transition-all"
                style={`width: ${form.progress.percentage ?? 0}%`}
            ></div>
        </div>
    {/if}

    <InputError message={form.errors.file} />

    <div class="flex items-center gap-4">
        <Button type="submit" disabled={form.processing || form.file === null}>
            {$t('common.upload_submit')}
        </Button>
    </div>
</form>
