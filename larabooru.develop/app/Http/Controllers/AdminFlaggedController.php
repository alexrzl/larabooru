<?php

namespace App\Http\Controllers;

use App\Actions\Moderation\ResolveFlagAction;
use App\Http\Resources\JsonApi\FlaggedPostResource;
use App\Models\FlaggedPostDetail;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Жалобы на посты (AI-Фаза 7.11, props `Admin/Flagged/Index` — docs/props-contract.md 10.3).
 *
 * Доступ — `moderation.view.queue`, разрешение — `moderation.resolve`.
 * Реальное время: канал `moderation.queue`, событие `PostFlagged` (ADR-0021);
 * продюсер события — Фаза 6, поэтому страница обновляется по PATCH-запросу.
 * Запись `moderation_actions` — Фаза 6.
 */
final class AdminFlaggedController extends Controller
{
    private const PER_PAGE = 40;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('moderation.view.queue'), 403);

        $flags = FlaggedPostDetail::query()
            ->with(['post.files', 'user'])
            ->where('is_resolved', false)
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/flagged/Index', [
            'flaggedPosts' => PaginationProps::wrap($flags, FlaggedPostResource::class),
            'stats' => [
                'total_pending' => FlaggedPostDetail::query()->where('is_resolved', false)->count(),
                'resolved_today' => FlaggedPostDetail::query()
                    ->where('is_resolved', true)
                    ->whereDate('resolved_at', now()->toDateString())
                    ->count(),
            ],
            'can' => ['resolve' => (bool) $request->user()?->can('moderation.resolve')],
        ]);
    }

    public function resolve(Request $request, FlaggedPostDetail $flag, ResolveFlagAction $action): RedirectResponse
    {
        abort_unless($request->user()->can('moderation.resolve'), 403);

        $action->execute($request->user(), $flag, $request->boolean('delete_post'));

        return back()->with('success', __('common.flag_resolved'));
    }
}
