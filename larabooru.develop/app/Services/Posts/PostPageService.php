<?php

namespace App\Services\Posts;

use App\Http\Resources\JsonApi\NoteResource;
use App\Http\Resources\JsonApi\PostDetailResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\PostTagHistoryResource;
use App\Models\Post;
use App\Services\Comments\CommentThreads;
use App\Services\Tags\SidebarTagsBuilder;
use Illuminate\Http\Request;

/**
 * Props страницы поста (G6 ревью 2026-12-12).
 *
 * Вынесено из `PostController`, чтобы контроллер оставался HTTP-адаптером
 * (ADR-0027): резолв/политика — снаружи, здесь — только сборка данных страницы
 * (`posts/Show`). Набор и форма props не меняются (docs/props-contract.md).
 */
final class PostPageService
{
    public function __construct(
        private readonly CommentThreads $comments,
        private readonly PostRailService $rail,
        private readonly PostNeighborsService $neighbors,
        private readonly RelatedPostsService $relatedPosts,
        private readonly SidebarTagsBuilder $sidebar,
        private readonly PostPermissions $permissions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Post $post, Request $request): array
    {
        $user = $request->user();

        // user.profile нужен для аватара автора в блоке информации.
        $post->load(['user.profile', 'files', 'tagHistories.user']);

        // B1: первые 50 комментариев (корни + их ответы), остальное — по курсору.
        $comments = $this->comments->page($post, $user);

        // Волна 9: полоса пула (±12 вокруг поста) и родство (родитель/дети).
        $railPool = $this->rail->pool($post, $request);

        return [
            // `resolve()` — props без JSON:API-обёртки `data` (props-contract 10.1).
            'post' => (new PostDetailResource($post))->resolve(),
            'neighbors' => $this->neighbors->neighbors($post, $request),
            'searchLabel' => $this->neighbors->searchLabel($post, $request),
            'pool' => $railPool['pool'],
            'pools' => $railPool['pools'],
            'kinship' => $this->rail->kinship($post, $request),
            'sidebarTags' => [
                'page' => $this->sidebar->page(
                    array_map('strval', $post->tags_array ?? []),
                    [],
                    true,
                    $user,
                ),
            ],
            'comments' => $comments['data'],
            'commentsMeta' => $comments['meta'],
            'notes' => NoteResource::collection($post->notes()->where('is_active', true)->get())->resolve(),
            'relatedPosts' => PostResource::collection($this->relatedPosts->posts($post, $user))->resolve(),
            'tagHistory' => PostTagHistoryResource::collection($post->tagHistories)->resolve(),
            'can' => $this->permissions->for($post, $user),
        ];
    }
}
