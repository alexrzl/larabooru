<?php

namespace App\Services\Tags;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Массовые операции над тегами (волна 15, `TODO.md` «массовые операции в списке»).
 *
 * Одна транзакция, одно действие на пачку; история — отдельной записью на
 * каждый тег (решение владельца 2026-12-05), поэтому группировки в истории нет.
 *
 * Защищённые теги (`is_protected`) отклоняют **всю пачку** до любых записей:
 * та же семантика, что у `App\Rules\TagNotProtected` (волна 13), но проверка
 * своя — нужен список имён и `withTrashed()`. Частично применить действие и
 * промолчать было бы хуже, чем отказать.
 *
 * Действие идемпотентно: теги, уже находящиеся в целевом состоянии (отключён,
 * удалён, та же категория), пропускаются без записи в историю.
 */
final class TagBulkService
{
    public const ACTION_CATEGORY = 'category';

    public const ACTION_DISABLE = 'disable';

    public const ACTION_ENABLE = 'enable';

    public const ACTION_DELETE = 'delete';

    public const ACTION_RESTORE = 'restore';

    /** @var list<string> */
    public const ACTIONS = [
        self::ACTION_CATEGORY,
        self::ACTION_DISABLE,
        self::ACTION_ENABLE,
        self::ACTION_DELETE,
        self::ACTION_RESTORE,
    ];

    /** Максимум тегов в пачке — размер страницы списка (`TagController::PER_PAGE`). */
    public const MAX_TAGS = 60;

    public function __construct(private readonly TagManagementService $management) {}

    /**
     * @param  list<int>  $tagIds
     * @param  string|null  $category  обязательна для `ACTION_CATEGORY`
     * @return int сколько тегов действительно изменилось
     *
     * @throws ValidationException если в пачке есть защищённый тег
     */
    public function execute(User $user, array $tagIds, string $action, ?string $category = null): int
    {
        // Чтение, проверка защиты и запись — в одной транзакции под
        // `lockForUpdate()`: тег нельзя «проскочить», став защищённым между
        // проверкой и изменением, а идемпотентность не зависит от гонки.
        // `withTrashed()` — восстановление обязано видеть мягко удалённые теги.
        return DB::transaction(function () use ($tagIds, $user, $action, $category): int {
            $tags = Tag::query()->withTrashed()->whereIn('id', $tagIds)->lockForUpdate()->get();

            $protected = $tags
                ->filter(static fn (Tag $tag): bool => (bool) $tag->is_protected)
                ->map(static fn (Tag $tag): string => (string) $tag->name)
                ->values();

            if ($protected->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'ids' => __('tags.bulk_protected', ['tags' => $protected->implode(', ')]),
                ]);
            }

            $applied = 0;

            foreach ($tags as $tag) {
                $applied += match ($action) {
                    self::ACTION_CATEGORY => $this->management->changeCategory($tag, (string) $category, $user) ? 1 : 0,
                    self::ACTION_DISABLE => $this->management->disable($tag, $user) ? 1 : 0,
                    self::ACTION_ENABLE => $this->management->enable($tag, $user) ? 1 : 0,
                    self::ACTION_DELETE => $this->management->delete($tag, $user) ? 1 : 0,
                    self::ACTION_RESTORE => $this->management->restore($tag, $user) ? 1 : 0,
                    default => 0,
                };
            }

            return $applied;
        });
    }
}
