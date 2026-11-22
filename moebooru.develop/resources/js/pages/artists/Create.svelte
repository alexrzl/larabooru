<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Artists/Create` (docs/props-contract.md; AI-Фаза 8, `ArtistController::create`). */
    interface Props {
        can?: { create: boolean };
    }

    let { can = { create: true } }: Props = $props();

    const form = useForm({ name: '', urls: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.transform((data) => ({
            name: data.name,
            urls: data.urls
                .split('\n')
                .map((url) => url.trim())
                .filter((url) => url !== ''),
        })).post('/artists');
    }
</script>

<AppHead title={$t('common.create')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="artists-create">
    <h1 class="text-lg font-semibold">{$t('common.create')}: {$t('common.artists')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="artist-name-create">{$t('common.artists')}</label>
        <Input id="artist-name-create" bind:value={form.name} disabled={!can.create} />
        <InputError message={form.errors.name} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="artist-urls-create">{$t('common.artist_urls')}</label>
        <Textarea id="artist-urls-create" bind:value={form.urls} rows={4} disabled={!can.create} />
        <p class="text-muted-foreground text-xs">{$t('common.url_add')} — по одной в строке</p>
        <InputError message={form.errors.urls} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.create || form.name === ''}>
            {$t('common.create')}
        </Button>
    </div>
</form>