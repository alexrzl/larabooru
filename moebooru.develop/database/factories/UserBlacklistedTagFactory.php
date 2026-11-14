<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserBlacklistedTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserBlacklistedTag>
 */
class UserBlacklistedTagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tags' => [],
        ];
    }
}
