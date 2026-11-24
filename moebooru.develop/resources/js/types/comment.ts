/**
 * Комментарий для Inertia-страниц (props `Posts/Show`; форма — `CommentResource`,
 * docs/props-contract.md 10.3).
 */
export type CommentItem = {
    ulid: string;
    post_id: number;
    /** ULID поста для ссылки `/posts/{ulid}` (числовой `post_id` маршрут не принимает). */
    post_ulid: string | null;
    body: string;
    is_spam: boolean;
    created_at: string | null;
    /** Краткая подпись автора (в API дублируется relationship `user`). */
    author?: { id: number | null; name: string | null };
};
