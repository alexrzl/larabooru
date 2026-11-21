<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    type UrlRow = {
        id: number;
        artist_id: number;
        url: string;
        normalized_url: string | null;
    };

    /** Props — `Artists/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.5). */
    interface Props {
        artist: {
            ulid: string;
            name: string;
            alias_name: string | null;
            group_name: string | null;
            created_at: string | null;
        };
        urls: UrlRow[];
        can: { edit: boolean };
    }

    let { artist, urls, can }: Props = $props();

    const form = useForm(untrack(() => ({
        name: artist.name,
        // Ссылки — по одной в строке; alias/group здесь не редактируются (отдельный шаг Фазы 6).
        urls: urls.map((url) => url.url).join('\n'),
    })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.transform((data) => ({
            name: data.name,
            urls: data.urls
                .split('\n')
                .map((url) => url.trim())
                .filter((url) => url !== ''),
        })).patch(`/artists/${artist.ulid}`);
    }
</script>

<AppHead title={$t('common.artist_edit')} />

<form class="mx-auto flex max-w-xl flex-col gap-5" onsubmit={submit} data-page="artists-edit">
    <h1 class="text-lg font-semibold">{$t('common.artist_edit')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="artist-name">{$t('common.artists')}</label>
        <Input id="artist-name" bind:value={form.name} disabled={!can.edit} />
        <InputError message={form.errors.name} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="artist-urls">{$t('common.artist_urls')}</label>
        <Textarea id="artist-urls" bind:value={form.urls} rows={5} disabled={!can.edit} />
        <InputError message={form.errors.urls} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.edit}>
            {$t('common.save')}
        </Button>
    </div>
</form>