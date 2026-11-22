<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;

/**
 * Правка поста (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Обновляет простые поля (`source`, `rating`, `visibility`, `parent_id`,
 * `is_warehoused`), теги — только через `UpdatePostTagsAction` (единая точка:
 * алиасы, импликации, история, канонический порядок ADR-0010).
 * Файлы и медиа здесь не трогаются — это зона `ProcessUploadedPostJob`.
 */
final class UpdatePostAction
{
    public function __construct(private readonly UpdatePostTagsAction $updateTags) {}

    /**
     * @param  array<string, mixed>  $data  результат `UpdatePostRequest::validated()`
     */
    public function execute(User $user, Post $post, array $data): Post
    {
        $attributes = array_intersect_key($data, array_flip([
            'source', 'rating', 'visibility', 'parent_id', 'is_warehoused',
        ]));

        if ($attributes !== []) {
            $post->update($attributes);
        }

        if (array_key_exists('tags', $data)) {
            $tags = preg_split('/\s+/', trim((string) ($data['tags'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

            $this->updateTags->execute($user, $post, is_array($tags) ? $tags : []);
        }

        return $post->refresh();
    }
}
