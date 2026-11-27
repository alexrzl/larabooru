<?php

namespace App\Http\Resources\JsonApi;

use App\Models\User;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;

/**
 * Пользователь (TZ_DEVELOPER.md 7.2, 10.2; AI-Фаза 5).
 *
 * `email` отдаётся только самому пользователю и админам.
 */
final class UserResource extends JsonApiResource
{
    public function type(): string
    {
        return 'users';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'handle' => $user->handle,
            'avatar' => $user->relationLoaded('profile') ? $user->profile?->avatar_path : null,
            'avatar_url' => $user->relationLoaded('profile')
                ? MediaUrl::forPath($user->profile?->avatar_path)
                : null,
            'email' => $this->when($this->isSelfOrAdmin($request, $user), $user->email),
            'locale' => $user->locale,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return ['profile' => UserProfileResource::class];
    }

    private function isSelfOrAdmin(Request $request, User $user): bool
    {
        $viewer = $request->user();

        return $viewer !== null && ($viewer->id === $user->id || $viewer->hasRole('admin'));
    }
}
