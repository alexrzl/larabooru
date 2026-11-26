<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\TagHistory;
use App\Services\Tags\TagHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * История тега: просмотр, откат, отключение и мягкое удаление.
 *
 * Доступ — модераторы и админы (`TagPolicy::manageHistory`).
 */
final class TagHistoryController extends Controller
{
    public function __construct(private readonly TagHistoryService $history) {}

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

        $tag->update(['is_disabled' => true]);
        $this->history->record($tag, request()->user(), 'disable', [
            'is_disabled' => ['from' => false, 'to' => true],
        ]);

        return back()->with('success', __('common.saved'));
    }

    public function enable(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $tag->update(['is_disabled' => false]);
        $this->history->record($tag, request()->user(), 'enable', [
            'is_disabled' => ['from' => true, 'to' => false],
        ]);

        return back()->with('success', __('common.saved'));
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $tag->delete();
        $this->history->record($tag, request()->user(), 'delete', [
            'deleted_at' => ['from' => null, 'to' => now()->toIso8601String()],
        ]);

        return back()->with('success', __('common.saved'));
    }

    public function restore(Tag $tag): RedirectResponse
    {
        Gate::authorize('manageHistory', $tag);

        $deletedAt = $tag->deleted_at?->toIso8601String();

        $tag->restore();
        $this->history->record($tag, request()->user(), 'restore', [
            'deleted_at' => ['from' => $deletedAt, 'to' => null],
        ]);

        return back()->with('success', __('common.saved'));
    }
}
