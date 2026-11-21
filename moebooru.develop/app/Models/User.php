<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $handle
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'handle', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Требуется ли подтверждённый e-mail (ADR-0013).
     *
     * Флаг `fortify.enforce_email_verification` (env `FORTIFY_EMAIL_VERIFICATION`):
     * local — false (верификация не требуется), staging/prod — true.
     * Сама фича Fortify включена всегда, чтобы существовали маршруты и UI.
     */
    public function hasVerifiedEmail(): bool
    {
        if (! config('fortify.enforce_email_verification', true)) {
            return true;
        }

        return ! is_null($this->email_verified_at);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_logged_in_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Профиль пользователя (1:1, TZ_AI.md 2.1).
     *
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Настройки пользователя (1:1, TZ_AI.md 2.1).
     *
     * @return HasOne<UserSetting, $this>
     */
    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    /**
     * Чёрный список тегов (TZ_AI.md 2.1).
     *
     * @return HasMany<UserBlacklistedTag, $this>
     */
    public function blacklistedTags(): HasMany
    {
        return $this->hasMany(UserBlacklistedTag::class);
    }

    /**
     * Подписки на теги (TZ_AI.md 2.1).
     *
     * @return HasMany<TagSubscription, $this>
     */
    public function tagSubscriptions(): HasMany
    {
        return $this->hasMany(TagSubscription::class);
    }

    /**
     * Журнал IP (TZ_AI.md 2.1).
     *
     * @return HasMany<IpLog, $this>
     */
    public function ipLogs(): HasMany
    {
        return $this->hasMany(IpLog::class);
    }

    /**
     * Баны пользователя (TZ_AI.md 2.1).
     *
     * @return HasMany<Ban, $this>
     */
    public function bans(): HasMany
    {
        return $this->hasMany(Ban::class);
    }

    /**
     * Записи о пользователе (TZ_AI.md 2.1).
     *
     * @return HasMany<UserRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(UserRecord::class);
    }

    /**
     * Посты пользователя (TZ_AI.md 2.2).
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Избранное пользователя (TZ_AI.md 2.2).
     *
     * @return HasMany<Favorite, $this>
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Комментарии пользователя (TZ_AI.md 2.5).
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Отправленные личные сообщения (TZ_AI.md 2.8).
     *
     * @return HasMany<Dmail, $this>
     */
    public function dmailsSent(): HasMany
    {
        return $this->hasMany(Dmail::class, 'from_id');
    }

    /**
     * Полученные личные сообщения (TZ_AI.md 2.8).
     *
     * @return HasMany<Dmail, $this>
     */
    public function dmailsReceived(): HasMany
    {
        return $this->hasMany(Dmail::class, 'to_id');
    }
}
