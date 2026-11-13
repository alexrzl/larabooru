import { currentLocale, translate } from '@/stores/locale';

/**
 * Композабл для перевода в `<script>`: `const { t } = useT(); t('common.save')`.
 *
 * В разметке используйте стор-версию: `{$t('common.welcome')}` — см. `@/stores/locale`.
 * Значение локали фиксируется на момент вызова; смена языка — это навигация Inertia,
 * поэтому компонент перерисовывается с новыми shared props.
 */
export function useT() {
    return {
        t: translate,
        locale: currentLocale(),
    };
}
