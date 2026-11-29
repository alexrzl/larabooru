/**
 * Комментарий для Inertia-страниц (props `Posts/Show`; форма — `CommentResource`,
 * docs/props-contract.md 10.3).
 *
 * `author.id` — внутренний id, он есть только у props (`CommentResource`).
 * В live-событиях публичного канала (`CommentPosted`) автор приходит как
 * `{handle, name}` без внутреннего id (Н15 пост-ревью 2026-11-23, ADR-0021 п. 8),
 * поэтому `id` здесь необязателен, а `handle` — публичный идентификатор (ADR-0023).
 */
export type CommentItem = {
    ulid: string;
    post_id: number;
    /**
     * ULID поста для live-событий и старого API.
     *
     * Для ссылок используйте `post_url`: по решению D-1 у публичного активного
     * поста канонический адрес — числовой `id`, у непубличного — ULID
     * (`App\Support\Posts\PostUrl`, зеркало `lib/post-url.ts`).
     */
    post_ulid: string | null;
    /** Готовая ссылка на пост (`/posts/{id}` или `/posts/{ulid}`), если известна. */
    post_url?: string | null;
    body: string;
    /** ULID родителя для ответов (один уровень вложенности) или `null`. */
    parent_ulid?: string | null;
    is_spam: boolean;
    /** Когда комментарий правили (показываем «изменено»), иначе `null`. */
    edited_at?: string | null;
    created_at: string | null;
    /** Краткая подпись автора (в API дублируется relationship `user`). */
    author?: {
        id?: number | null;
        name: string | null;
        handle?: string | null;
    };
};
