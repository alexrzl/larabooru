<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Services\Posts\PostHierarchyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Передача детей другому родителю без удаления (волна 24).
 *
 * Старый родитель остаётся на сайте (и в пулах), но без детей; выбранный
 * ребёнок становится корнем, остальные дети переходят к нему. Глубина ≤ 1
 * сохраняется, пулы не трогаются.
 */
final class TransferPostChildrenAction
{
    public function __construct(private readonly PostHierarchyService $hierarchy) {}

    public function execute(Post $post, string $newParentUlid): void
    {
        DB::transaction(function () use ($post, $newParentUlid): void {
            $child = Post::query()
                ->where('ulid', Str::upper($newParentUlid))
                ->where('parent_id', $post->getKey())
                ->first();

            if (! $child instanceof Post) {
                throw ValidationException::withMessages([
                    'new_parent_ulid' => __('posts.delete_parent_not_child'),
                ]);
            }

            try {
                $this->hierarchy->reparentChildren(
                    (int) $post->getKey(),
                    (int) $child->getKey(),
                );
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'new_parent_ulid' => __('posts.delete_parent_not_child'),
                ]);
            }
        });
    }
}
