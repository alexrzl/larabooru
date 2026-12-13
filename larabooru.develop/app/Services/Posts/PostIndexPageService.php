<?php

namespace App\Services\Posts;

use App\Http\Resources\JsonApi\PostResource;
use App\Http\Resources\JsonApi\TagResource;
use App\Models\Post;
use App\Services\Tags\SidebarTagsBuilder;
use App\Support\Inertia\PaginationProps;
use App\Support\Media\MediaSettings;
use Illuminate\Http\Request;

/**
 * Props ленты постов (G6 ревью 2026-12-12).
 *
 * Одна сборка для двух входов: `/posts` (`PostController::index`) и главная в
 * режиме `latest` (`HomeController`). Раньше главная вызывала метод контроллера
 * напрямую — после разгрузки это была бы зависимость контроллера от контроллера.
 *
 * @see docs/adr/0027-layer-boundaries.md
 */
final class PostIndexPageService
{
    public function __construct(
        private readonly PostListFilters $filters,
        private readonly PostFeedService $feed,
        private readonly SidebarTagsBuilder $sidebar,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Request $request): array
    {
        $filters = $this->filters->fromRequest($request);

        ['tags' => $tags, 'posts' => $paginator] = $this->feed->page($filters, $request->user());

        return [
            'posts' => PaginationProps::wrap($paginator, PostResource::class),
            'filters' => $filters,
            'sidebarTags' => [
                'page' => $this->sidebar->page(
                    $this->sidebar->namesFromPosts($paginator->getCollection()),
                    $tags,
                    false,
                    $request->user(),
                ),
            ],
            'relatedTags' => TagResource::collection($this->feed->relatedTags($tags)),
            'can' => ['create_post' => (bool) $request->user()?->can('create', Post::class)],
            'limits' => [
                'image' => MediaSettings::imageLimit(),
                'video' => MediaSettings::videoLimit(),
            ],
            'extensions' => [
                'image' => (array) config('media.allowed.image_extensions', []),
                'video' => (array) config('media.allowed.video_extensions', []),
            ],
        ];
    }
}
