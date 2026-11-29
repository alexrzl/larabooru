/**
 * Гибридный адрес поста на клиенте (решение D-1, ревью 2026-11-28).
 *
 * Зеркало `App\Support\Posts\PostUrl`: публичный активный пост адресуется
 * числовым `id`, все остальные (`unlisted`, `private`, скрытые, в обработке) —
 * только ULID. Если видимость/статус неизвестны (например, карточка сетки
 * строится из `PostResource` без этих полей), считаем пост публичным.
 */
export type PostAddress = {
    id: number;
    ulid: string;
    visibility?: string | null;
    status?: string | null;
};

/** Можно ли адресовать пост по числовому id (публичный и активный). */
export function isCanonicalPostAddress(post: PostAddress): boolean {
    return (
        (post.visibility ?? 'public') === 'public' &&
        (post.status ?? 'active') === 'active'
    );
}

/** Путь поста по правилу гибридного адреса: `/posts/42` или `/posts/{ulid}`. */
export function postPath(post: PostAddress): string {
    return `/posts/${
        isCanonicalPostAddress(post) ? post.id : post.ulid
    }`;
}

/** Абсолютный адрес (для `rel=canonical`). */
export function postAbsoluteUrl(
    post: PostAddress,
    origin: string = window.location.origin,
): string {
    return `${origin}${postPath(post)}`;
}
