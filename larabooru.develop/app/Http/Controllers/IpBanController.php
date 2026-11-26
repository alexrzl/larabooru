<?php

namespace App\Http\Controllers;

use App\Actions\Moderation\BanIpAction;
use App\Http\Requests\StoreIpBanRequest;
use App\Http\Resources\JsonApi\IpBanResource;
use App\Models\IpBan;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Баны IP-адресов (AI-Фаза 7.11, props — docs/props-contract.md).
 *
 * Доступ — право `users.ban`. Один активный бан на адрес (unique `ip_addr`).
 * Логирование в `moderation_actions` — Фаза 6:
 *
 * @see docs/pseudocode/Moderation/BanIpAction.md
 */
final class IpBanController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('users.ban'), 403);

        $bans = IpBan::query()
            ->with('bannedBy')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/ip-bans/Index', [
            'bans' => PaginationProps::wrap($bans, IpBanResource::class),
            'can' => ['ban' => true],
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('users.ban'), 403);

        return redirect()->route('admin.ip-bans.index', ['modal' => 'create']);
    }

    public function store(StoreIpBanRequest $request, BanIpAction $action): RedirectResponse
    {
        $data = $request->validated();

        $action->execute(
            $request->user(),
            (string) $data['ip_addr'],
            $data['reason'] ?? null,
            isset($data['expires_at']) ? Carbon::parse((string) $data['expires_at']) : null,
        );

        return redirect()->route('admin.ip-bans.index')->with('success', __('common.ip_banned'));
    }

    public function destroy(Request $request, IpBan $ipBan): RedirectResponse
    {
        abort_unless($request->user()->can('users.ban'), 403);

        $ipBan->delete();

        return back()->with('success', __('common.ip_unbanned'));
    }
}
