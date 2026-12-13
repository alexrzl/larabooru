<?php

namespace App\Actions\Tags;

use App\Jobs\ApplyTagImplicationJob;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\Models\TagImplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Одобрение импликации (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Снимает `is_pending` (резолвер начнёт добавлять консеквент новым постам) и
 * запускает джобу, которая добавляет консеквент существующим постам с предикатом
 * и пересчитывает `tags_array`/счётчики.
 *
 * B4 ревью 2026-12-12: как и у алиаса, флаг меняется атомарно
 * (`UPDATE ... WHERE is_pending = true`), журнал и диспатч — в той же транзакции;
 * двойное одобрение даёт ровно одну запись и одну джобу.
 */
final class ApproveTagImplicationAction
{
    public function execute(User $user, TagImplication $implication): void
    {
        $approved = DB::transaction(function () use ($user, $implication): bool {
            // Защита от изменений: защищённые теги не участвуют в авто-импликациях.
            $protected = Tag::query()
                ->whereIn('id', [(int) $implication->predicate_id, (int) $implication->consequent_id])
                ->where('is_protected', true)
                ->exists();

            if ($protected) {
                throw ValidationException::withMessages(['implication' => __('common.tag_protected')]);
            }

            $updated = TagImplication::query()
                ->whereKey($implication->getKey())
                ->where('is_pending', true)
                ->update(['is_pending' => false]);

            if ($updated === 0) {
                return false;
            }

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => 'tag_implication_approve',
                'subject_type' => 'tag_implications',
                'subject_id' => $implication->getKey(),
                'reason' => $implication->reason,
                'metadata' => ['predicate_id' => (int) $implication->predicate_id, 'consequent_id' => (int) $implication->consequent_id],
            ]);

            ApplyTagImplicationJob::dispatch((int) $implication->getKey());

            return true;
        });

        if (! $approved) {
            throw ValidationException::withMessages(['implication' => __('common.implication_already_approved')]);
        }

        $implication->refresh();
    }
}
