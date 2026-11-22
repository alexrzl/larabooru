<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Аутентификация API v1 (TZ_DEVELOPER.md 7.1, ADR-0009).
 *
 * Токены Sanctum: вход по e-mail/паролю выдаёт токен с abilities,
 * `logout` отзывает текущий токен, `tokens` показывает активные токены.
 * Пароли проверяются `Hash::check` вручную (не `Auth::attempt`), чтобы не
 * открывать сессию для API-клиента.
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
     * Базовые abilities по роли: чтение/запись контента, модерация — стаффу.
     *
     * @return list<string>
     */
    private function abilitiesFor(User $user): array
    {
        $abilities = ['posts.read', 'posts.write', 'tags.write', 'notes.write', 'dmail'];

        if ($user->hasAnyRole(['moderator', 'admin'])) {
            $abilities[] = 'admin';
        }

        return $abilities;
    }
}
