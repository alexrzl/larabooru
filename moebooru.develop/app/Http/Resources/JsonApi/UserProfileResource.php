<?php

namespace App\Http\Resources\JsonApi;

use App\Models\UserProfile;
use Illuminate\Http\Request;

/**
 * Профиль пользователя (TZ_DEVELOPER.md 7.2; AI-Фаза 5).
 */
final class UserProfileResource extends JsonApiResource
{
    public function type(): string
    {
        return 'user_profiles';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UserProfile $profile */
        $profile = $this->resource;

        return [
            'id' => $profile->id,
            'user_id' => $profile->user_id,
            'avatar_path' => $profile->avatar_path,
            'bio' => $profile->bio,
        ];
    }
}
