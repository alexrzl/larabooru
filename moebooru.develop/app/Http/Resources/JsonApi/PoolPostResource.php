<?php

namespace App\Http\Resources\JsonApi;

use App\Models\PoolPost;
use Illuminate\Http\Request;

/**
 * Позиция поста в пуле (TZ_DEVELOPER.md 4.5: `pool_post`; AI-Фаза 5).
 */
final class PoolPostResource extends JsonApiResource
{
    public function type(): string
    {
        return 'pool_posts';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PoolPost $poolPost */
        $poolPost = $this->resource;

        return [
            'id' => $poolPost->id,
            'pool_id' => $poolPost->pool_id,
            'post_id' => $poolPost->post_id,
            'sequence' => $poolPost->sequence,
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'pool' => PoolResource::class,
            'post' => PostResource::class,
        ];
    }
}
