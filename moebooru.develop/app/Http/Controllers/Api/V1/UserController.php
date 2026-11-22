<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\AdminUserResource;
use App\Models\User;
use App\Models\UserBlacklistedTag;
use App\Models\UserSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Users API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Только стафф (`ability:admin`): список с поиском по имени/handle/e-mail и
 * карточка пользователя. Логика — та же, что у админ-страницы
 * (`AdminUserResource`: роли, статус бана, аватар).
 */
final class UserController extends Controller
{
    private const PER_PAGE = 30;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->with(['roles', 'profile', 'bans'])
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                $inner->where('name', 'ilike', '%'.$search.'%')
                    ->orWhere('handle', 'ilike', $search.'%')
                    ->orWhere('email', 'ilike', '%'.$search.'%');
            }))
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $users->getCollection()
                ->map(fn (User $user): array => (new AdminUserResource($user))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function show(User $user): JsonResponse
    {
        $user->load(['roles', 'profile', 'bans']);

        return response()->json(['data' => (new AdminUserResource($user))->resolve()]);
    }

    /**
     * Настройки пользователя (стафф). Дефолты совпадают с миграцией.
     */
    public function settings(User $user): JsonResponse
    {
        $settings = UserSetting::query()->firstOrCreate(['user_id' => $user->getKey()], [
            'per_page' => 20,
            'default_image_size' => 'sample',
            'show_samples' => true,
            'hide_ads' => false,
            'receive_dmails' => true,
            'comment_filter' => '',
        ]);

        return response()->json([
            'data' => [
                'per_page' => (int) $settings->per_page,
                'default_image_size' => (string) $settings->default_image_size,
                'show_samples' => (bool) $settings->show_samples,
                'hide_ads' => (bool) $settings->hide_ads,
                'receive_dmails' => (bool) $settings->receive_dmails,
                'comment_filter' => (string) $settings->comment_filter,
            ],
        ]);
    }

    /**
     * Чёрный список тегов пользователя (стафф): `text[]` из `user_blacklisted_tags`.
     */
    public function blacklist(User $user): JsonResponse
    {
        $tags = UserBlacklistedTag::query()
            ->where('user_id', $user->getKey())
            ->value('tags');

        return response()->json([
            'data' => ['tags' => is_array($tags) ? array_values($tags) : []],
        ]);
    }
}
