<script module lang="ts">
    import { edit as editAppearance } from '@/routes/appearance';

    export const layout = {
        breadcrumbs: [
            {
                title: 'auth.settings_appearance_breadcrumb',
                href: editAppearance(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppearanceTabs from '@/components/AppearanceTabs.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ColorSchemeTabs from '@/components/ColorSchemeTabs.svelte';
    import Heading from '@/components/Heading.svelte';
    import { t } from '@/stores/locale';
</script>

<AppHead title={$t('auth.settings_appearance_breadcrumb')} />

<h1 class="sr-only">{$t('auth.settings_appearance_breadcrumb')}</h1>

<div class="space-y-6">
    <Heading
        variant="small"
        title={$t('auth.appearance')}
        description={$t('auth.appearance_description')}
    />
    <AppearanceTabs />

    <Heading
        variant="small"
        title={$t('common.color_scheme_title')}
        description={$t('common.color_scheme_description')}
    />
    <ColorSchemeTabs />
</div>
