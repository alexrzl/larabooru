<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Tag;
use Illuminate\Http\Request;

/**
 * Тег (TZ_DEVELOPER.md 10.3: `id`, `name`, `slug`, `category`, `post_count`,
 * `safe_post_count`, `is_ambiguous`, `cached_related` — по запросу).
 *
 * `cached_related` отдаётся, когда его просят: `?include=related` или
 * `?with_related=1` (иначе поле не попадает в ответ).
 */
final class TagResource extends JsonApiResource
{
    public function type(): string
    {
        return 'tags';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Tag $tag */
        $tag = $this->resource;

        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'category' => $tag->category,
            'post_count' => $tag->post_count,
            'safe_post_count' => $tag->safe_post_count,
            'is_ambiguous' => (bool) $tag->is_ambiguous,
            'is_disabled' => (bool) $tag->is_disabled,
            'is_protected' => (bool) $tag->is_protected,
            // Мягко удалён: список стаффа с `?trashed=1` умеет их показывать,
            // чтобы массовое «восстановить» было достижимо (волна 15).
            'trashed' => $tag->trashed(),
            'cached_related' => $this->when($this->wantsRelated($request), $tag->cached_related ?? []),
        ];
    }

    private function wantsRelated(Request $request): bool
    {
        if ($request->boolean('with_related')) {
            return true;
        }

        $include = $request->query('include');

        return is_string($include) && in_array('related', array_map('trim', explode(',', $include)), true);
    }
}
