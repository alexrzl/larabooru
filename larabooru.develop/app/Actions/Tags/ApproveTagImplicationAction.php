<?php

namespace App\Actions\Tags;

use App\Jobs\ApplyTagImplicationJob;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\Models\TagImplication;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Одобрение импликации (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Снимает `is_pending` (резолвер начнёт добавлять консеквент новым постам) и
 * запускает джобу, которая добавляет консеквент существующим постам с предикатом
 * и пересчитывает `tags_array`/счётчики.
 */
final class ApproveTagImplicationAction
{
    public function execute(User $user, TagImplication $implication): void
    {
        if (! $implication->is_pending) {
            throw ValidationException::withMessages(['implication' => __('common.implication_already_approved')]);
        }

        // Защита от изменений: защищённые теги не участвуют в авто-импликациях.
        $protected = Tag::query()
            ->whereIn('id', [$implication->predicate_id, $implication->consequent_id])
            ->where('is_protected', true)
            ->exists();

        if ($protected) {
            throw ValidationException::withMessages(['implication' => __('common.tag_protected')]);
        }

        $implication->update(['is_pending' => false]);

        ModerationAction::query()->create([
            'actor_id' => $user->getKey(),
            'action' => 'tag_implication_approve',
            'subject_type' => 'tag_implications',
            'subject_id' => $implication->getKey(),
            'reason' => $implication->reason,
            'metadata' => ['predicate_id' => (int) $implication->predicate_id, 'consequent_id' => (int) $implication->consequent_id],
        ]);

        ApplyTagImplicationJob::dispatch((int) $implication->getKey());
    }
}
