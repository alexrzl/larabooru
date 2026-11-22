<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Tags\ApproveTagAliasAction;
use App\Actions\Tags\ApproveTagImplicationAction;
use App\Http\Controllers\Controller;
use App\Models\TagAlias;
use App\Models\TagImplication;
use Illuminate\Http\JsonResponse;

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
