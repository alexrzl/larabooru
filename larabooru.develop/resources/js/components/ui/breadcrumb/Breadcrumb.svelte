<script lang="ts">
    import { t } from '@/stores/locale';
</script>

<nav aria-label={$t('common.breadcrumb')} class="text-sm">
    <slot />
</nav>
