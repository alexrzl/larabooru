<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Ban;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Бан пользователя (TZ_DEVELOPER.md 4.3, 6.5; AI-Фаза 7.11 — админка).
 *
 * Для списка достаточно `id`, кого забанили, причина, срок и кто выдал.
 */
final class BanResource extends JsonApiResource
{
    public function type(): string
    {
        return 'bans';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Ban $ban */
        $ban = $this->resource;

        return [
            'id' => $ban->id,
            'user' => $ban->relationLoaded('user') && $ban->user !== null
                ? ['id' => $ban->user->id, 'name' => $ban->user->name, 'handle' => (string) $ban->user->handle]
                : null,
            'reason' => $ban->reason,
            'expires_at' => $ban->expires_at?->toIso8601String(),
            'is_active' => $ban->expires_at === null || $ban->expires_at->greaterThan(Carbon::now()),
            'banned_by_name' => $ban->relationLoaded('bannedBy') ? $ban->bannedBy?->name : null,
            'created_at' => $ban->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'user' => UserResource::class,
        ];
    }
}
