<script module lang="ts">
    import { edit as editAppearance } from '@/routes/appearance';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Appearance settings',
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

<AppHead title="Appearance settings" />

<h1 class="sr-only">Appearance settings</h1>

<div class="space-y-6">
    <Heading
        variant="small"
        title="Appearance settings"
        description="Update the appearance settings for your account"
    />
    <AppearanceTabs />

    <Heading
        variant="small"
        title={$t('common.color_scheme_title')}
        description={$t('common.color_scheme_description')}
    />
    <ColorSchemeTabs />
</div>
