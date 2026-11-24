<?php

namespace App\Models;

use Database\Factories\IpBanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Бан по IP (TZ_AI.md 2.1). Один активный бан на IP (`unique(ip_addr)`).
 *
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
#[Fillable(['ip_addr', 'reason', 'expires_at', 'banned_by', 'created_at'])]
class IpBan extends Model
{
    /** @use HasFactory<IpBanFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }

    /**
     * Действует ли сейчас бан для адреса (С2 пост-ревью 2026-11-23).
     *
     * `expires_at = null` — бессрочный бан. Адрес нормализуется так же, как при
     * создании бана (`BanIpAction`): `strtolower(trim())`, иначе IPv6-адреса
     * в разном регистре не совпадут.
     */
    public static function activeFor(string $ip): bool
    {
        $address = strtolower(trim($ip));

        if ($address === '') {
            return false;
        }

        return self::query()
            ->where('ip_addr', $address)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }
}
