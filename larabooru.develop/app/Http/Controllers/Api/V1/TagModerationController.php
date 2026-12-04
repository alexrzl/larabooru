<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Tags\ApproveTagAliasAction;
use App\Actions\Tags\ApproveTagImplicationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTagAliasRequest;
use App\Http\Requests\StoreTagImplicationRequest;
use App\Http\Resources\JsonApi\TagAliasResource;
use App\Http\Resources\JsonApi\TagImplicationResource;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Rules\TagNotProtected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Модерация тегов через API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Одобрение и отклонение предложений алиасов/импликаций. Доступ — только
 * стафф (`ability:admin`), чтобы не плодить отдельные политики для API;
 * бизнес-логика — существующие Actions (`ApproveTagAliasAction`,
 * `ApproveTagImplicationAction`), которые снимают `is_pending` и запускают
 * джобы переименования/применения.
 */
final class TagModerationController extends Controller
{
    /**
     * Предложение алиаса (`tags.alias.manage`). Создаётся как ожидающее:
     * одобрение — отдельный эндпоинт, который снимает `is_pending` и запускает
     * джобу переименования.
     */
    public function storeAlias(StoreTagAliasRequest $request): JsonResponse
    {
        $data = $request->validated();

        $alias = TagAlias::query()->create([
            'name' => (string) $data['name'],
            'alias_id' => (int) $data['alias_id'],
            'is_pending' => true,
            'creator_id' => $request->user()?->getKey(),
            'reason' => $data['reason'] ?? null,
        ]);

        return response()->json(['data' => (new TagAliasResource($alias))->resolve()], 201);
    }

    public function updateAlias(Request $request, TagAlias $alias): JsonResponse
    {
        Gate::authorize('approve', $alias);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', Rule::unique('tag_aliases', 'name')->ignore($alias->getKey())],
            // Волна 13: цель алиаса не переназначается на защищённый тег.
            'alias_id' => ['sometimes', 'integer', Rule::exists('tags', 'id'), new TagNotProtected],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        // Одобрение — только через `/approve`: там снимается `is_pending` и
        // запускается джоба переименования постов.
        $alias->update($data);

        return response()->json(['data' => (new TagAliasResource($alias->refresh()))->resolve()]);
    }

    public function storeImplication(StoreTagImplicationRequest $request): JsonResponse
    {
        $data = $request->validated();

        $implication = TagImplication::query()->create([
            'predicate_id' => (int) $data['predicate_id'],
            'consequent_id' => (int) $data['consequent_id'],
            'is_pending' => true,
            'creator_id' => $request->user()?->getKey(),
            'reason' => $data['reason'] ?? null,
        ]);

        return response()->json(['data' => (new TagImplicationResource($implication))->resolve()], 201);
    }

    public function updateImplication(Request $request, TagImplication $implication): JsonResponse
    {
        Gate::authorize('approve', $implication);

        $data = $request->validate([
            'predicate_id' => ['sometimes', 'integer', Rule::exists('tags', 'id')],
            // Волна 13: следствие импликации не переназначается на защищённый тег.
            'consequent_id' => ['sometimes', 'integer', 'different:predicate_id', Rule::exists('tags', 'id'), new TagNotProtected],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $implication->update($data);

        return response()->json(['data' => (new TagImplicationResource($implication->refresh()))->resolve()]);
    }

    public function approveAlias(TagAlias $alias, ApproveTagAliasAction $action): JsonResponse
    {
        $action->execute(request()->user(), $alias);

        return response()->json(['data' => ['id' => $alias->getKey(), 'is_pending' => false]]);
    }

    public function destroyAlias(TagAlias $alias): JsonResponse
    {
        $alias->delete();

        return response()->json(null, 204);
    }

    public function approveImplication(TagImplication $implication, ApproveTagImplicationAction $action): JsonResponse
    {
        $action->execute(request()->user(), $implication);

        return response()->json(['data' => ['id' => $implication->getKey(), 'is_pending' => false]]);
    }

    public function destroyImplication(TagImplication $implication): JsonResponse
    {
        $implication->delete();

        return response()->json(null, 204);
    }
}
