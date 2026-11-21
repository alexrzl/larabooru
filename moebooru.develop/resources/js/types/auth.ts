/**
 * Пользователь в глобальных props `auth.user` (TZ_DEVELOPER.md 10.2,
 * расширено полями `email`/`avatar` для UI starter kit — 2026-11-14).
 */
export type User = {
    id: number;
    name: string;
    /** Публичный идентификатор (ADR-0023): поиск, упоминания, ссылки. */
    handle: string;
    email: string;
    avatar: string | null;
    /** Разрешения spatie (имена, напр. `posts.create`) */
    permissions: string[];
    /** Роли spatie: `user` | `moderator` | `admin` */
    roles: string[];
};

export type Auth = {
    user: User | null;
};

/** Сообщения для тостов и баннеров (TZ_DEVELOPER.md 10.2) */
export type FlashMessages = {
    success?: string;
    error?: string;
    info?: string;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
