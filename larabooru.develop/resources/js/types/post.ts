/**
 * Посты и заметки (TZ_DEVELOPER.md 10.3, 7.3; ADR-0011).
 *
 * `PostCardData` — поля краткого `PostResource`: ровно то, что приходит в props
 * сетки и карточки (медиа-URL строит бэкенд через `App\Support\Media\MediaUrl`).
 */
export type PostRating = 'safe' | 'questionable' | 'explicit';

export type PostCardData = {
    /** Числовой id — канонический адрес поста (`/posts/{id}`). */
    id: number;
    ulid: string;
    preview_url: string | null;
    sample_url: string | null;
    width: number | null;
    height: number | null;
    // Рейтинг ограничен CHECK-констрейнтом в БД (TZ_DEVELOPER.md 4.2) — только три значения.
    rating: PostRating;
    score: number;
    tags: string[];
    is_favorited: boolean;
    file_ext: string | null;
};

/** Пост в пуле (волна 23): плюс дочерние посты, которые есть в этом же пуле. */
export type PoolPostChild = {
    id: number;
    ulid: string;
};

export type PoolPostData = PostCardData & {
    children_in_pool: PoolPostChild[];
    /** Волна 25: у поста есть родитель (показываем бейдж «вариант»). */
    is_variant: boolean;
    /** ULID родителя, если он виден зрителю. */
    parent_ulid: string | null;
    /** Родитель тоже входит в этот пул. */
    parent_in_pool: boolean;
};

/** Тело DELETE поста из пула: что сделать с детьми. */
export type RemoveFromPoolPayload = {
    with_children: boolean;
    new_parent_ulid: string | null;
};

/** Расширения, которые проигрываются как видео (TZ_DEVELOPER.md 1.4, ADR-0008). */
export const VIDEO_EXTENSIONS = ['webm', 'mp4'] as const;

export function isVideoPost(post: Pick<PostCardData, 'file_ext'>): boolean {
    const extension = (post.file_ext ?? '').toLowerCase();

    return (VIDEO_EXTENSIONS as readonly string[]).includes(extension);
}

/** Типы геометрии заметок (7.3, ADR-0011). */
export type NoteType = 'rectangle' | 'point' | 'polygon' | 'link';

export type NoteGeometry =
    | { x: number; y: number; w: number; h: number }
    | { x: number; y: number }
    | { points: [number, number][] }
    | { from: [number, number]; to: [number, number] };

export type NoteData = {
    ulid: string;
    type: NoteType;
    geometry: NoteGeometry;
    body: string | null;
    is_active: boolean;
};
