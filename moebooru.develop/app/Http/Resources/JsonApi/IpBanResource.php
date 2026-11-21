<?php

namespace App\Http\Resources\JsonApi;

use App\Models\IpBan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Бан IP-адреса (TZ_DEVELOPER.md 4.3, 6.5; AI-Фаза 7.11 — админка).
 */
final class IpBanResource extends JsonApiResource
{
    public function type(): string
    {
        return 'ip_bans';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var IpBan $ban */
        $ban = $this->resource;

        return [
            'id' => $ban->id,
            'ip_addr' => $ban->ip_addr,
            'reason' => $ban->reason,
            'expires_at' => $ban->expires_at?->toIso8601String(),
            'is_active' => $ban->expires_at === null || $ban->expires_at->greaterThan(Carbon::now()),
            'banned_by_name' => $ban->relationLoaded('bannedBy') ? $ban->bannedBy?->name : null,
            'created_at' => $ban->created_at?->toIso8601String(),
        ];
    }
}
