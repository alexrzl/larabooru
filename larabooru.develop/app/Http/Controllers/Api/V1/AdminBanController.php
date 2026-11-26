<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\BanResource;
use App\Http\Resources\JsonApi\IpBanResource;
use App\Models\Ban;
use App\Models\IpBan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin API v1: баны (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Только стафф (`ability:admin`): список банов пользователей и IP-банов.
 * Выдача/разбан — веб-интерфейс (`/admin/bans`), API-запись следующий срез.
 */
final class AdminBanController extends Controller
{
    private const PER_PAGE = 50;

    private const MAX_PER_PAGE = 200;

    public function bans(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $bans = Ban::query()
            ->with(['user', 'bannedBy'])
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $bans->getCollection()
                ->map(fn (Ban $ban): array => (new BanResource($ban))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $bans->currentPage(),
                'last_page' => $bans->lastPage(),
                'per_page' => $bans->perPage(),
                'total' => $bans->total(),
            ],
        ]);
    }

    public function ipBans(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $bans = IpBan::query()
            ->with('bannedBy')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $bans->getCollection()
                ->map(fn (IpBan $ban): array => (new IpBanResource($ban))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $bans->currentPage(),
                'last_page' => $bans->lastPage(),
                'per_page' => $bans->perPage(),
                'total' => $bans->total(),
            ],
        ]);
    }
}
