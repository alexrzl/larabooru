<?php

namespace App\Http\Controllers;

use App\Actions\Moderation\BanUserAction;
use App\Http\Requests\StoreBanRequest;
use App\Http\Resources\JsonApi\BanResource;
use App\Models\Ban;
use App\Models\ModerationAction;
use App\Models\User;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('users.ban'), 403);

        return redirect()->route('admin.bans.index', ['modal' => 'create']);
    }

    public function store(StoreBanRequest $request, BanUserAction $action): RedirectResponse
    {
        $data = $request->validated();
        $target = User::query()->findOrFail((int) $data['user_id']);

        abort_unless($request->user()->can('ban', $target), 403);

        $action->execute(
            $request->user(),
            $target,
            $data['reason'] ?? null,
            isset($data['expires_at']) ? Carbon::parse((string) $data['expires_at']) : null,
        );

        // Куда вернуть: со страницы банов — в список банов, из модалки
        // пользователя (`/admin/users`) — обратно в список, без `?modal`.
        $previous = url()->previous();
        $path = (string) parse_url($previous, PHP_URL_PATH);

        if ($path === '' || str_starts_with($path, '/admin/bans')) {
            return redirect()->route('admin.bans.index')->with('success', __('common.user_banned'));
        }

        $query = (string) parse_url($previous, PHP_URL_QUERY);
        parse_str($query, $params);
        unset($params['modal'], $params['id']);

        return redirect()
            ->to($path.($params !== [] ? '?'.http_build_query($params) : ''))
            ->with('success', __('common.user_banned'));
    }

    public function destroy(Request $request, Ban $ban): RedirectResponse
    {
        abort_unless($request->user()->can('users.ban'), 403);

        ModerationAction::query()->create([
            'actor_id' => $request->user()->getKey(),
            'action' => 'unban',
            'subject_type' => 'users',
            'subject_id' => $ban->user_id,
            'reason' => null,
            'metadata' => ['ban_id' => $ban->getKey()],
        ]);

        $ban->delete();

        return back()->with('success', __('common.user_unbanned'));
    }
}
