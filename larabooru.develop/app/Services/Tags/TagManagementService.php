<?php

namespace App\Services\Tags;

use App\Jobs\RewriteTagArraysJob;
use App\Models\Tag;
use App\Models\User;
use App\Support\Tags\PostTagArrays;
use Illuminate\Support\Facades\DB;

/**
 * Одиночные операции над тегом: отключение, включение, мягкое удаление,
 * восстановление и смена категории пачкой (волна 15).
 *
 * Единственный путь для операций **состояния** (отключение/включение/мягкое
 * удаление/восстановление): им пользуются и диалог истории
 * (`TagHistoryController`), и массовые операции (`TagBulkService`). Правка
 * категории из модалки тега остаётся в `TagController::update`: там одна
 * правка = одна запись истории с общим дифом (имя + категория + флаги), и
 * разбивать его на отдельные записи было бы хуже.
 *
 * Каждая операция пишет запись в историю и возвращает `true` только при
 * фактическом изменении — поэтому и массовая операция, и повторное одиночное
 * действие не плодят записи «без изменений».
 *
 * Защита (`is_protected`) здесь не проверяется: ручные правки модератора и
 * админа разрешены, запрет касается автоматических изменений и массовых
 * операций (проверка в `TagBulkService`).
 */
final class TagManagementService
{
    public function __construct(private readonly TagHistoryService $history) {}

    public function disable(Tag $tag, ?User $user): bool
    {
        if ((bool) $tag->is_disabled) {
            return false;
        }

        $tag->update(['is_disabled' => true]);

        $this->history->record($tag, $user, 'disable', [
            'is_disabled' => ['from' => false, 'to' => true],
        ]);

        return true;
    }

    public function enable(Tag $tag, ?User $user): bool
    {
        if (! (bool) $tag->is_disabled) {
            return false;
        }

        $tag->update(['is_disabled' => false]);

        $this->history->record($tag, $user, 'enable', [
            'is_disabled' => ['from' => true, 'to' => false],
        ]);

        return true;
    }

    public function delete(Tag $tag, ?User $user): bool
    {
        if ($tag->trashed()) {
            return false;
        }

        $tag->delete();

        $this->history->record($tag, $user, 'delete', [
            'deleted_at' => ['from' => null, 'to' => now()->toIso8601String()],
        ]);

        return true;
    }

    public function restore(Tag $tag, ?User $user): bool
    {
        if (! $tag->trashed()) {
            return false;
        }

        $deletedAt = $tag->deleted_at?->toIso8601String();

        $tag->restore();

        $this->history->record($tag, $user, 'restore', [
            'deleted_at' => ['from' => $deletedAt, 'to' => null],
        ]);

        return true;
    }

    public function changeCategory(Tag $tag, string $category, ?User $user): bool
    {
        if ((string) $tag->category === $category) {
            return false;
        }

        $previous = (string) $tag->category;

        // Follow-up шага 4: категория задаёт канонический порядок `tags_array`,
        // поэтому синхронизируем сразу (как `RenameTagAction`), а не ждём
        // ночную сверку. `TagBulkService` уже держит транзакцию и блокировку.
        DB::transaction(function () use ($tag, $category): void {
            $tag->update(['category' => $category]);
            PostTagArrays::syncForTag((int) $tag->getKey());
        });

        RewriteTagArraysJob::dispatch((int) $tag->getKey());

        $this->history->record($tag, $user, 'update', [
            'category' => ['from' => $previous, 'to' => $category],
        ]);

        return true;
    }
}
