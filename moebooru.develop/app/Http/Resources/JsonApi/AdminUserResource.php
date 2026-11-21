<?php

namespace App\Http\Resources\JsonApi;

use App\Models\User;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;

/**
 * Пользователь в админке (AI-Фаза 7.11): к API-ресурсу добавлены роли и статус
 * бана, поэтому это отдельный ресурс, а не расширение `UserResource`.
 */
final class AdminUserResource extends JsonApiResource
{
    public function type(): string
    {
        return 'admin_users';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $activeBan = $user->relationLoaded('bans')
            ? $user->bans
                ->filter(static fn ($ban): bool => $ban->expires_at === null || $ban->expires_at->isFuture())
                ->sortByDesc('id')
                ->first()
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'handle' => (string) $user->handle,
            'email' => $user->email,
            'avatar' => MediaUrl::forPath($user->profile?->avatar_path),
            'bio' => $user->profile?->bio,
            'roles' => $user->relationLoaded('roles') ? $user->roles->pluck('name')->all() : [],
            'is_banned' => $activeBan !== null,
            'banned_until' => $activeBan?->expires_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
