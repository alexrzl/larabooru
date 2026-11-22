<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\TagResource;
use App\Models\Tag;
use App\Services\Tags\RelatedTagsService;
use Illuminate\Http\JsonResponse;

/**
 * Related tags API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Обёртка над `RelatedTagsService::related()` — тем же источником, что и
 * веб-страница тега (кэш `related` инвалидируется слушателем `PostTagsUpdated`).
 */
final class RelatedTagsController extends Controller
{
    public function show(Tag $tag, RelatedTagsService $related): JsonResponse
    {
        $entries = $related->related($tag);
        $ids = array_map(static fn (array $entry): int => (int) $entry['id'], $entries);

        $tags = Tag::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $data = [];

        foreach ($ids as $id) {
            $model = $tags->get($id);

            if ($model instanceof Tag) {
                $data[] = (new TagResource($model))->resolve();
            }
        }

        return response()->json(['data' => $data]);
    }
}
