<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostHierarchyService;
use Illuminate\Support\Facades\DB;

/**
 * Правка поста (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Обновляет простые поля (`source`, `rating`, `visibility`, `parent_id`,
 * `is_warehoused`), теги — только через `UpdatePostTagsAction` (единая точка:
 * алиасы, импликации, история, канонический порядок ADR-0010).
 * При смене родителя пересчитывается денормализованный `has_children` у старого
 * и нового родителя (волна 10).
 * Файлы и медиа здесь не трогаются — это зона `ProcessUploadedPostJob`.
 */
final class UpdatePostAction
{
    public function __construct(
        private readonly UpdatePostTagsAction $updateTags,
        private readonly PostHierarchyService $hierarchy,
    ) {}

    /**
     * @param  array<string, mixed>  $data  результат `UpdatePostRequest::validated()`
     */
    public function execute(User $user, Post $post, array $data): Post
    {
        $attributes = array_intersect_key($data, array_flip([
            'source', 'rating', 'visibility', 'parent_id', 'is_warehoused',
        ]));

        DB::transaction(function () use ($user, $post, $data, $attributes): void {
            $oldParentId = $post->parent_id === null ? null : (int) $post->parent_id;

            if ($attributes !== []) {
                $post->update($attributes);
            }

            $newParentId = $post->parent_id === null ? null : (int) $post->parent_id;

            if ($oldParentId !== $newParentId) {
                // Флаг `has_children` считается по неудалённым детям; без этого
                // полоса родства не узнала бы о новых/ушедших детях.
                //
                // Блокировки берём в одном порядке — по id: два встречных переноса
                // (A→B и B→A) иначе лочили бы строки в разном порядке и давали
                // deadlock.
                $parents = array_values(array_unique(array_filter(
                    [$oldParentId, $newParentId],
                    static fn (?int $parentId): bool => $parentId !== null,
                )));
                sort($parents);

                foreach ($parents as $parentId) {
                    $this->hierarchy->refresh($parentId);
                }
            }

            if (array_key_exists('tags', $data)) {
                $tags = preg_split('/\s+/', trim((string) ($data['tags'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

                $this->updateTags->execute($user, $post, is_array($tags) ? $tags : []);
            }
        });

        return $post->refresh();
    }
}
