/**
 * Payload'ы broadcast-событий и имена каналов (TZ_DEVELOPER.md 6, ADR-0021).
 *
 * Контракт синхронизирован с PHP: изменение = правка раздела 6 ТЗ + ADR-0021
 * + этот файл + `useEcho.ts` в одном PR. Имя события на клиенте — basename
 * класса PHP (`PostScoreChanged` → `.listen('.PostScoreChanged', …)`).
 *
 * Внешние сущности — ULID; внутренние id (`user_id`, `banned_by`) приходят
 * только на приватные каналы владельца и стаффа. На публичных каналах автор
 * отдаётся как `{handle, name}` (Н15 пост-ревью 2026-11-23, ADR-0021 п. 8).
 */

export type CommentPostedPayload = {
    post_ulid: string;
    comment_ulid: string;
    /** ULID родителя для ответов (один уровень вложенности) или `null`. */
    parent_ulid?: string | null;
    /** Публичный идентификатор автора: `handle` (ADR-0023), внутренний `id` не отдаётся. */
    author: { handle: string | null; name: string | null };
    body: string;
    created_at: string;
};

export type NoteUpdatedPayload = {
    post_ulid: string;
    note_ulid: string;
    version: number;
    is_active: boolean;
};

export type PostStatusChangedPayload = {
    post_ulid: string;
    status: string;
};

export type PostScoreChangedPayload = {
    post_ulid: string;
    new_score: number;
};

export type ForumReplyPostedPayload = {
    topic_ulid: string;
    forum_post_ulid: string;
    parent_ulid: string | null;
    /** Публичный идентификатор автора: `handle` (ADR-0023), внутренний `id` не отдаётся. */
    author: { handle: string | null; name: string | null };
    body: string;
    created_at: string;
};

export type PostFlaggedPayload = {
    post_ulid: string;
    reason: string | null;
    flagged_at: string;
};

export type CommentFlaggedPayload = {
    comment_ulid: string;
    post_ulid: string;
    reason: string | null;
    flagged_at: string;
};

/** Уведомление в интерфейсе (колокольчик): `UserNotificationCreated` в `private-user.{id}`. */
export type UserNotificationPayload = {
    notification_id: string;
    unread_count: number;
};

export type DmailReceivedPayload = {
    dmail_ulid: string;
    thread_ulid: string;
    from: { id: number; name: string };
    subject: string;
};

export type TagSubscriptionMatchPayload = {
    tag: { id: number; name: string };
    post_ulid: string;
};

export type UserBannedPayload = {
    user_id: number;
    reason: string | null;
    expires_at: string | null;
    banned_by: number | null;
};

export type JobProgressUpdatedPayload = {
    job_task_ulid: string;
    type: string;
    status: string;
    progress: number;
};

export type AnalyticsUpdatedPayload = {
    date: string;
    metrics: { metric: string; dimension: string; value: number }[];
};

export type JobFailedPayload = {
    job_task_ulid: string;
    queue: string;
    job_class: string;
    error_message: string | null;
};

/** Карта «имя события → payload»: типизирует подписки в `useEcho()`. */
export type BroadcastEventMap = {
    CommentPosted: CommentPostedPayload;
    NoteUpdated: NoteUpdatedPayload;
    PostStatusChanged: PostStatusChangedPayload;
    PostScoreChanged: PostScoreChangedPayload;
    ForumReplyPosted: ForumReplyPostedPayload;
    PostFlagged: PostFlaggedPayload;
    CommentFlagged: CommentFlaggedPayload;
    DmailReceived: DmailReceivedPayload;
    TagSubscriptionMatch: TagSubscriptionMatchPayload;
    UserBanned: UserBannedPayload;
    JobProgressUpdated: JobProgressUpdatedPayload;
    UserNotificationCreated: UserNotificationPayload;
    AnalyticsUpdated: AnalyticsUpdatedPayload;
    JobFailed: JobFailedPayload;
};

export type BroadcastEventName = keyof BroadcastEventMap;

/**
 * Каналы: базовые имена без префиксов (Laravel сам добавляет `private-`
 * и `presence-`). `presence.online` из раздела 6 — presence-канал `online`.
 */
export const channels = {
    online: 'online',
    user: (userId: number | string): string => `user.${userId}`,
    userJobs: (userId: number | string): string => `user.${userId}.jobs`,
    post: (postUlid: string): string => `post.${postUlid}`,
    forumTopic: (topicUlid: string): string => `forum.topic.${topicUlid}`,
    moderationQueue: 'moderation.queue',
    adminDashboard: 'admin.dashboard',
} as const;
