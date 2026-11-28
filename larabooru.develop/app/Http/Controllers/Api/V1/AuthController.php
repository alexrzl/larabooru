<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ban;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Аутентификация API v1 (TZ_DEVELOPER.md 7.1, ADR-0009).
 *
 * Токены Sanctum: вход по e-mail/паролю выдаёт токен с abilities,
 * `logout` отзывает текущий токен, `tokens` показывает активные токены,
 * `revokeToken` — отдельный токен. Пароли проверяются `Hash::check` вручную
 * (не `Auth::attempt`), чтобы не открывать сессию для API-клиента.
 *
 * Логин проверяет активный бан и подтверждённый e-mail, но НЕ проходит
 * двухфакторный challenge: API-клиентам второй фактор нечем подтвердить
 * (отдельное решение — отдельный `two-factor-challenge`). Поэтому при
 * включённом 2FA токен выдаётся только на чтение — см. `abilitiesFor()`
 * (B15, решение D-2). Паритета с веб-входом по второму фактору нет.
 */
final class AuthController extends Controller
{
    private const DEVICE_NAME_MAX = 100;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:'.self::DEVICE_NAME_MAX],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null || ! Hash::check((string) $data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (Ban::activeForUser((int) $user->getKey())) {
            throw ValidationException::withMessages([
                'email' => [__('common.account_banned')],
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => [__('common.email_not_verified')],
            ]);
        }

        $abilities = $this->abilitiesFor($user);
        $token = $user->createToken($data['device_name'] ?? 'api-v1', $abilities);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'abilities' => $abilities,
            'user' => ['id' => $user->getKey(), 'name' => $user->name, 'handle' => (string) $user->handle],
        ], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Token revoked.']);
    }

    /**
     * Отзыв одного токена (С6 пост-ревью): раньше можно было отозвать только текущий.
     */
    public function revokeToken(Request $request, string $token): JsonResponse
    {
        $deleted = $request->user()?->tokens()->whereKey($token)->delete();

        abort_if(($deleted ?? 0) === 0, 404);

        return response()->json(['message' => 'Token revoked.']);
    }

    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()?->tokens()
            ->orderByDesc('id')
            ->get(['id', 'name', 'abilities', 'last_used_at', 'created_at'])
            ->map(static fn (mixed $token): array => [
                'id' => (int) $token->getKey(),
                'name' => (string) $token->name,
                'abilities' => (array) $token->abilities,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->all() ?? [];

        return response()->json(['data' => $tokens]);
    }

    /**
     * Abilities токена по роли и состоянию второго фактора.
     *
     * API не выполняет `two-factor-challenge`, поэтому пользователю с включённым
     * 2FA выдаётся минимальный набор — только `posts.read`. Иначе украденный
     * пароль давал бы токен с `posts.write`, `tags.write`, `notes.write`,
     * `dmail` (и `admin` у стаффа) в обход второго фактора (B15, решение D-2).
     * Полноценный API-вход с `two-factor-challenge` — отдельная задача.
     *
     * Для пользователей без 2FA набор прежний: чтение/запись контента и DMail,
     * `admin` — только стаффу (ADR-0013). Токены ограничены по сроку
     * (`sanctum.expiration`).
     *
     * @return list<string>
     */
    private function abilitiesFor(User $user): array
    {
        if ($user->hasEnabledTwoFactorAuthentication()) {
            return ['posts.read'];
        }

        $abilities = ['posts.read', 'posts.write', 'tags.write', 'notes.write', 'dmail'];

        if ($user->hasAnyRole(['moderator', 'admin'])) {
            $abilities[] = 'admin';
        }

        return $abilities;
    }
}
