<?php

namespace App\Actions\Tags;

use App\Jobs\ApplyTagAliasJob;
use App\Models\ModerationAction;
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

        ModerationAction::query()->create([
            'actor_id' => $user->getKey(),
            'action' => 'tag_alias_approve',
            'subject_type' => 'tag_aliases',
            'subject_id' => $alias->getKey(),
            'reason' => $alias->reason,
            'metadata' => ['name' => (string) $alias->name, 'alias_id' => (int) $alias->alias_id],
        ]);

        ApplyTagAliasJob::dispatch((int) $alias->getKey());
    }
}
