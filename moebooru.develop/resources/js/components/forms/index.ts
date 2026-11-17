/**
 * Формы (AI-Фаза 6.2).
 *
 * `FormError` отдельным компонентом не создаётся: его роль уже выполняет
 * `components/InputError.svelte` (starter kit) — по решению 2026-11-17
 * существующие компоненты не дублируются. В `InputError` добавлен проп `id`,
 * чтобы `FormField` связывал сообщение с полем через `aria-describedby`.
 */
export { default as FormField } from './FormField.svelte';
