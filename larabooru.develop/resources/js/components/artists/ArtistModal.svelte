<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /**
     * Модальная форма художника: создание со списка (`/artists?modal=create`)
     * и редактирование со страницы художника (`/artists/{ulid}?modal=edit`).
     * Ссылки вводятся по одной в строке и уходят массивом (StoreArtistRequest).
     */
    type Artist = { ulid: string; name: string };
    type UrlRow = { url: string };

    let {
        mode,
        artist = null,
        urls = [],
    }: {
        mode: 'create' | 'edit';
        artist?: Artist | null;
        urls?: UrlRow[];
    } = $props();

    // svelte-ignore state_referenced_locally
    const form = useForm(
        untrack(() => ({
            name: artist?.name ?? '',
            urls: urls.map((row) => row.url).join('\n'),
        })),
    );

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        const request = form.transform((data) => ({
            name: data.name,
            urls: data.urls
                .split('\n')
                .map((url) => url.trim())
                .filter((url) => url !== ''),
        }));

        if (mode === 'edit' && artist !== null) {
            request.patch(`/artists/${artist.ulid}`, { preserveScroll: true });

            return;
        }

        request.post('/artists', { preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={mode === 'edit'
        ? $t('common.artist_edit')
        : `${$t('common.create')}: ${$t('common.artists')}`}
    subtitle={$t('artists.artist_form_hint')}
    size="md"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={mode === 'edit' ? $t('common.save') : $t('common.create')}
    formId="artist-form"
    errors={form.errors}
>
    <form id="artist-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.artists')}
            for="artist-name"
            required
            error={form.errors.name}
        >
            <Input
                id="artist-name"
                bind:value={form.name}
                disabled={form.processing}
                autocomplete="off"
            />
        </FormField>

        <FormField
            label={$t('common.artist_urls')}
            for="artist-urls"
            hint={$t('artists.artist_urls_hint')}
            error={form.errors.urls}
        >
            <Textarea
                id="artist-urls"
                bind:value={form.urls}
                rows={5}
                disabled={form.processing}
            />
        </FormField>
    </form>
</EntityModal>
