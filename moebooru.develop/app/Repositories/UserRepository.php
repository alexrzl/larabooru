<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Кэширующий репозиторий пользователей (TZ_DEVELOPER.md 4.4, Фаза 4).
 *
 * Ключ `user:{id}`, TTL — как у постов и тегов (1 час).
 */
final class UserRepository
{
    /** TTL кэша пользователя (секунды) — 1 час. */
    public const TTL_USER = 3600;

    public function findCached(int $id): ?User
    {
        /** @var User|null $user */
        $user = Cache::remember(
            $this->cacheKey($id),
            self::TTL_USER,
            fn (): ?User => User::query()->with('profile')->find($id),
        );

        return $user;
    }

    public function invalidateCache(User|int $user): void
    {
        $id = $user instanceof User ? (int) $user->id : $user;

        Cache::forget($this->cacheKey($id));
    }

    public function cacheKey(int $userId): string
    {
        return "user:{$userId}";
    }
}
