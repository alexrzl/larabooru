<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBanRequest;
use App\Http\Resources\JsonApi\BanResource;
use App\Models\Ban;
use App\Models\User;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Баны пользователей (AI-Фаза 7.11, props — docs/props-contract.md).
 *
 * Доступ — право `users.ban` (`UserPolicy::ban`, отдельной политики `bans` нет).
 * Запись `moderation_actions` и broadcast `UserBanned` — Фаза 6:
 *
 * @see docs/pseudocode/Moderation/BanUserAction.md
 */
final class BanController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('users.ban'), 403);

        $bans = Ban::query()
            ->with(['user', 'bannedBy'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/bans/Index', [
            'bans' => PaginationProps::wrap($bans, BanResource::class),
            'can' => ['ban' => true],
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('users.ban'), 403);

        return Inertia::render('admin/bans/Create');
    }

    public function store(StoreBanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $target = User::query()->findOrFail((int) $data['user_id']);

        abort_unless($request->user()->can('ban', $target), 403);

        Ban::query()->create([
            'user_id' => $target->getKey(),
            'reason' => $data['reason'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'banned_by' => $request->user()?->getKey(),
        ]);

        return redirect()->route('admin.bans.index')->with('success', __('common.user_banned'));
    }

    public function destroy(Request $request, Ban $ban): RedirectResponse
    {
        abort_unless($request->user()->can('users.ban'), 403);

        $ban->delete();

        return back()->with('success', __('common.user_unbanned'));
    }
}
