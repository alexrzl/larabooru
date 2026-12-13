<?php

namespace App\Actions\Tags;

use App\Jobs\ApplyTagAliasJob;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Одобрение алиаса тега (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Снимает `is_pending` (резолвер тут же начинает разворачивать имя источника)
 * и запускает джобу, которая переименовывает теги у уже существующих постов:
 * `post_tag` источника заменяется на целевой тег, `tags_array`/`tags_string`
 * пересчитываются (ADR-0010). Уведомление — flash при одобрении (согласовано
 * с владельцем 2026-11-22).
 *
 * B4 ревью 2026-12-12: флаг, журнал и диспатч — в одной транзакции, а смена
 * `is_pending` атомарна (`UPDATE ... WHERE is_pending = true` + число строк).
 * Двойное/конкурентное одобрение даёт ровно одну запись журнала и одну джобу;
 * проигравший получает ошибку валидации вместо тихого повтора.
 */
final class ApproveTagAliasAction
{
    public function execute(User $user, TagAlias $alias): void
    {
        $approved = DB::transaction(function () use ($user, $alias): bool {
            // Защита цели — внутри транзакции: `is_protected` мог измениться
            // между проверкой в валидации и этим моментом.
            // Follow-up шага 4: цель может быть мягко удалена — тогда одобрение
            // увело бы алиас «в пустоту» (резолвер не найдёт тег). Требуем
            // живую цель; `withTrashed()` нужен, чтобы отличить «нет цели» от
            // «цель удалена».
            $target = Tag::withTrashed()->whereKey($alias->alias_id)->first();

            if ($target === null || $target->trashed()) {
                throw ValidationException::withMessages(['alias' => __('common.alias_target_missing')]);
            }

            if ($target->is_protected) {
                throw ValidationException::withMessages(['alias' => __('common.tag_protected')]);
            }

            $updated = TagAlias::query()
                ->whereKey($alias->getKey())
                ->where('is_pending', true)
                ->update(['is_pending' => false]);

            if ($updated === 0) {
                return false;
            }

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => 'tag_alias_approve',
                'subject_type' => 'tag_aliases',
                'subject_id' => $alias->getKey(),
                'reason' => $alias->reason,
                'metadata' => ['name' => (string) $alias->name, 'alias_id' => (int) $alias->alias_id],
            ]);

            // `after_commit=true` (B2): в проде джоба уйдёт только после коммита.
            ApplyTagAliasJob::dispatch((int) $alias->getKey());

            return true;
        });

        if (! $approved) {
            throw ValidationException::withMessages(['alias' => __('common.alias_already_approved')]);
        }

        $alias->refresh();
    }
}
