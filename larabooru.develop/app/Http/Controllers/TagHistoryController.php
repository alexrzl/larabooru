<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\TagHistory;
use App\Services\Tags\TagHistoryService;
use App\Services\Tags\TagManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * История тега: просмотр, откат, отключение и мягкое удаление.
 *
 * Доступ — модераторы и админы (`TagPolicy::manageHistory`). Сами операции
 * живут в `TagManagementService` (волна 15): тот же путь использует массовая
 * операция, поэтому поведение и запись в историю совпадают.
 */
final class TagHistoryController extends Controller
{
    public function __construct(
        private readonly TagHistoryService $history,
        private readonly TagManagementService $management,
    ) {}

    public function index(Request $request, Tag $tag): JsonResponse
    {
        Gate::authorize('manageHistory', $tag);

        $entries = TagHistory::query()
            ->where('tag_id', $tag->getKey())
            ->with('user:id,name')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (TagHistory $entry): array => [
                'id' => $entry->getKey(),
                'action' => $entry->action,
                'changes' => $entry->changes,
                'user' => $entry->user?->name,
                'created_at' => $entry->created_at?->toIso8601String(),
            ])
            ->all();

        return response()->json([
            'history' => $entries,
            'tag' => [
                'ulid' => $tag->slug,
                'name' => $tag->name,
                'is_disabled' => (bool) $tag->is_disabled,
                'deleted' => $tag->trashed(),
            ],
        ]);
    }

    public function revert(Request $request, Tag $tag, TagHistory $history): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);
        abort_unless((int) $history->tag_id === (int) $tag->getKey(), 404);

        $this->history->revert($tag, $history, $request->user());

        return back()->with('success', __('common.saved'));
    }

    public function disable(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $changed = $this->management->disable($tag, request()->user());

        return $this->saved($changed);
    }

    public function enable(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $changed = $this->management->enable($tag, request()->user());

        return $this->saved($changed);
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $changed = $this->management->delete($tag, request()->user());

        return $this->saved($changed);
    }

    public function restore(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $changed = $this->management->restore($tag, request()->user());

        return $this->saved($changed);
    }

    /**
     * Повторное одиночное действие (тег уже отключён/удалён) не пишет историю,
     * поэтому и флеш честный: «сохранено» только при фактическом изменении.
     */
    private function saved(bool $changed): RedirectResponse
    {
        return back()->with(
            'success',
            $changed ? __('common.saved') : __('tags.nothing_changed'),
        );
    }
}
