<?php

namespace App\Actions\Tags;

use App\Jobs\ApplyTagAliasJob;
use App\Models\TagAlias;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Одобрение алиаса тега (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Снимает `is_pending` (резолвер тут же начинает разворачивать имя источника)
 * и запускает джобу, которая переименовывает теги у уже существующих постов:
 * `post_tag` источника заменяется на целевой тег, `tags_array`/`tags_string`
 * пересчитываются (ADR-0010). Уведомление — flash при одобрении (согласовано
 * с владельцем 2026-11-22).
 */
final class ApproveTagAliasAction
{
    public function execute(User $user, TagAlias $alias): void
    {
        if (! $alias->is_pending) {
            throw ValidationException::withMessages(['alias' => __('common.alias_already_approved')]);
        }

        $alias->update(['is_pending' => false]);

        ApplyTagAliasJob::dispatch((int) $alias->getKey());
    }
}
