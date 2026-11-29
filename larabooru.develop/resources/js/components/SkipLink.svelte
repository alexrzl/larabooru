<script lang="ts">
    import { t } from '@/stores/locale';
</script>

<!--
    Skip-link (V1, WCAG 2.4.1): первый фокусируемый элемент документа —
    клавиатурный пользователь может сразу перейти к `<main id="main">`,
    не проходя шапку и сайдбар. Видим только при фокусе.
-->
<a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:rounded-md focus:border focus:bg-background focus:px-3 focus:py-2 focus:text-sm focus:shadow-md"
>
    {$t('common.skip_to_content')}
</a>
