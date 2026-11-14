import { page } from '@inertiajs/svelte';
import type { User } from '@/types/auth';

/**
 * Доступ к текущему пользователю и его правам (TZ_DEVELOPER.md 10.2).
 *
 * Права приходят в глобальных props `auth.user.permissions` / `auth.user.roles`
 * (вычисляются на сервере). На клиенте — только отображение: проверки
 * доступа всё равно повторяются на сервере (Policies / middleware).
 *
 * ```svelte
 * const { user, can, hasRole } = useAuth();
 * {#if can('posts.create')}<Button>Загрузить</Button>{/if}
 * ```
 *
 * Реактивность: `page` из Inertia — реактивный объект, поэтому обращения
 * из шаблона перерисовываются после навигации.
 */
export function useAuth() {
    const user = (): User | null => page.props.auth.user;

    return {
        /** Текущий пользователь или `null` для гостя. */
        user,
        isAuthenticated: (): boolean => user() !== null,
        /** Есть ли у пользователя разрешение spatie (напр. `posts.create`). */
        can: (permission: string): boolean =>
            user()?.permissions.includes(permission) ?? false,
        /** Есть ли у пользователя роль (напр. `admin`). */
        hasRole: (role: string): boolean =>
            user()?.roles.includes(role) ?? false,
    };
}
