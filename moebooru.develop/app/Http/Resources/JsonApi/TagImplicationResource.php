<?php

namespace App\Http\Resources\JsonApi;

use App\Models\TagImplication;
use Illuminate\Http\Request;

/**
 * Импликация тегов (TZ_DEVELOPER.md 7.2: `/api/v1/tag_implications`; AI-Фаза 5).
 */
final class TagImplicationResource extends JsonApiResource
{
    public function type(): string
    {
        return 'tag_implications';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TagImplication $implication */
        $implication = $this->resource;

        return [
            'id' => $implication->id,
            'predicate_id' => $implication->predicate_id,
            'consequent_id' => $implication->consequent_id,
            // Краткие подписи тегов для Inertia-страницы (props `Tags/Implications`);
            // в API полные данные — через relationships `predicate`/`consequent`.
            'predicate_name' => $implication->relationLoaded('predicate') ? $implication->predicate?->name : null,
            'consequent_name' => $implication->relationLoaded('consequent') ? $implication->consequent?->name : null,
            'is_pending' => (bool) $implication->is_pending,
            'reason' => $implication->reason,
            'created_at' => $implication->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'predicate' => TagResource::class,
            'consequent' => TagResource::class,
            'creator' => UserResource::class,
        ];
    }
}
