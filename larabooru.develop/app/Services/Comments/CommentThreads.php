<?php

namespace App\Services\Comments;

use App\Http\Resources\JsonApi\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Страницы комментариев поста (B1, волна 4).
 *
 * Раньше страница поста отдавала **все** комментарии: пост с 1000+ комментариев
 * рендерился секундами. Теперь — первые 50 «корней» и их ответы, а остальное
 * грузится кнопкой «Показать ещё» по курсору.
 *
 * Пагинация идёт по корневым комментариям (`parent_id IS NULL`), а ответы
 * добираются к уже выбранным корням: иначе на границе страницы ответ мог
 * остаться без своего родителя и пропасть из списка.
 */
final class CommentThreads
{
    public const PER_PAGE = 50;

    /**
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array{total: int, has_more: bool, next_cursor: string|null}
     * }
     */
    public function page(Post $post, ?User $viewer, ?string $cursor = null): array
    {
        $base = $this->baseQuery($post, $viewer);

        $roots = (clone $base)
            ->whereNull('parent_id')
            ->orderBy('id')
            ->cursorPaginate(self::PER_PAGE, ['*'], 'cursor', $cursor);

        $rootIds = collect($roots->items())->pluck('id')->all();

        /** @var Collection<int, Comment> $replies */
        $replies = $rootIds === []
            ? collect()
            : (clone $base)->whereIn('parent_id', $rootIds)->orderBy('id')->get();

        $items = collect($roots->items())
            ->concat($replies)
            ->sortBy('id')
            ->values();

        /** @var list<array<string, mixed>> $data */
        $data = CommentResource::collection($items)->resolve();

        return [
            'data' => $data,
            'meta' => [
                'total' => (int) (clone $base)->count(),
                'has_more' => $roots->hasMorePages(),
                'next_cursor' => $roots->nextCursor()?->encode(),
            ],
        ];
    }

    /**
     * @return Builder<Comment>
     */
    private function baseQuery(Post $post, ?User $viewer): Builder
    {
        // Спам видят только модераторы (CommentPolicy::view), а список отдаётся
        // массивом — фильтруем запрос, а не каждый ресурс.
        $isStaff = $viewer?->can('comments.moderate') ?? false;

        return Comment::query()
            ->where('post_id', $post->getKey())
            ->with(['user', 'parent'])
            ->when(! $isStaff, static function (Builder $query): void {
                $query->where('is_spam', false);
            });
    }
}
