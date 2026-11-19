/**
 * Комментарий для Inertia-страниц (props `Posts/Show`; форма — `CommentResource`,
 * docs/props-contract.md 10.3).
 */
export type CommentItem = {
    ulid: string;
    post_id: number;
    body: string;
    is_spam: boolean;
    created_at: string | null;
    /** Краткая подпись автора (в API дублируется relationship `user`). */
    author?: { id: number | null; name: string | null };
};
