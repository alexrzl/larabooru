<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserSetting>
 */
class UserSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'per_page' => 20,
            'default_image_size' => 'sample',
            'show_samples' => true,
            'hide_ads' => false,
            'receive_dmails' => true,
            'comment_filter' => '',
        ];
    }
}
